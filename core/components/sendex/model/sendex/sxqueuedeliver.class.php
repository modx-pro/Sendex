<?php

require_once dirname(__FILE__) . '/sxqueueclaim.class.php';
require_once dirname(__FILE__) . '/sxsendexevent.class.php';

/**
 * Deliver one queue email with claim/retry (#55, #105) and send events (#104 A1).
 *
 * sendMail return values:
 * - true: sent
 * - false: skip (row already claimed or plugin skip)
 * - string: mail error (release claim + sxOnQueueSendFailed)
 */
class sxQueueDeliver
{
    /**
     * @param object $queue sxQueue-like with get/set/toArray/save
     * @param callable $sendMail function (object $queue): true|false|string
     * @return true|false|string true on sent, false if not claimed or skipped, string on mail error
     */
    public static function send($queue, $sendMail)
    {
        $xpdo = $queue->xpdo;
        if (!sxQueueClaim::tryClaim($xpdo, (int) $queue->get('id'))) {
            return false;
        }
        $claimStrategy = sxQueueClaim::lastStrategy();
        $claimToken = sxQueueClaim::lastClaimToken();
        $snapshot = self::queueSnapshot($queue);

        // A throwing template chunk, plugin or mailer must not abort the whole
        // flush: convert it to the mail-error path so the claimed row still
        // goes through backoff/drop by max attempts instead of cycling every
        // lease interval as a poison pill (#267).
        try {
            $result = call_user_func($sendMail, $queue);
        } catch (Throwable $e) {
            $result = 'send exception: ' . $e->getMessage();
        }
        if ($result === true) {
            if ($claimStrategy === 'lease') {
                self::dropClaimedRow($queue, $xpdo, $claimToken);
            }
            return true;
        }

        // Plugin skip or soft abort: consume queue row, no retry.
        if ($result === false) {
            if ($claimStrategy === 'lease') {
                self::dropClaimedRow($queue, $xpdo, $claimToken);
            }
            return false;
        }

        $requeueFailed = false;
        $droppedByLimit = false;
        if ($claimStrategy === 'lease') {
            $releaseResult = self::releaseOrDropForRetry($queue, $xpdo, $claimToken);
            $droppedByLimit = ($releaseResult === 'dropped');
        } else {
            $maxAttempts = self::maxAttempts($xpdo);
            $attempts = isset($snapshot['attempts']) ? ((int) $snapshot['attempts'] + 1) : 1;
            $snapshot['attempts'] = $attempts;
            if (method_exists($queue, 'set')) {
                $queue->set('attempts', $attempts);
            }
            if ($maxAttempts > 0 && $attempts >= $maxAttempts) {
                $droppedByLimit = true;
                self::logMaxAttempts($xpdo, $queue, $attempts, $maxAttempts);
            } else {
                $requeueFailed = !self::requeueFromSnapshot($xpdo, $snapshot);
            }
        }

        $error = is_string($result) ? $result : 'unknown error';
        if ($requeueFailed) {
            $error .= ' | requeue failed: queue item may be lost';
        }
        if ($droppedByLimit) {
            $error .= ' | dropped: max attempts reached';
        }
        $failedParams = array(
            'queue' => $queue,
            'error' => $error,
        );
        sxSendexEvent::invoke($xpdo, 'sxOnQueueSendFailed', $failedParams);

        if (method_exists($xpdo, 'log')) {
            $xpdo->log(
                defined('xPDO::LOG_LEVEL_ERROR') ? constant('xPDO::LOG_LEVEL_ERROR') : 3,
                'Sendex queue send failed after claim: ' . $error
            );
        }

        if ($requeueFailed) {
            return $error;
        }

        return $result;
    }

    /**
     * Drop a claimed row without letting a drop failure escape as a send
     * failure: at the success/skip callsites the outcome is already decided,
     * so the caller must not retry the row as failed (#306).
     *
     * @param object $queue
     * @param object|null $xpdo
     * @param string $claimToken
     * @return void
     */
    private static function dropClaimedRow($queue, $xpdo, $claimToken)
    {
        try {
            self::dropQueueRow($queue, $xpdo, $claimToken);
        } catch (Throwable $e) {
            if (is_object($xpdo) && method_exists($xpdo, 'log')) {
                $xpdo->log(
                    defined('xPDO::LOG_LEVEL_ERROR') ? constant('xPDO::LOG_LEVEL_ERROR') : 3,
                    '[Sendex] Could not drop sent queue row ' . (int) $queue->get('id') . ': ' . $e->getMessage()
                );
            }
        }
    }

    /**
     * @param object $queue
     * @param object|null $xpdo
     * @param string $claimToken
     * @return void
     */
    private static function dropQueueRow($queue, $xpdo = null, $claimToken = '')
    {
        $claimToken = is_string($claimToken) ? $claimToken : '';
        $id = (int) $queue->get('id');
        if ($claimToken !== '' && is_object($xpdo)) {
            $deleted = self::deleteRowByToken($xpdo, $id, $claimToken);
            if ($deleted === true) {
                return;
            }
            // SQL error or ownership mismatch: only pin if we can still prove ownership.
            if (self::pinClaimAsConsumedByToken($xpdo, $id, $claimToken)) {
                return;
            }
            // Unknown state: avoid touching a row that may have been reclaimed.
            if (method_exists($xpdo, 'log')) {
                $xpdo->log(
                    defined('xPDO::LOG_LEVEL_WARN') ? constant('xPDO::LOG_LEVEL_WARN') : 2,
                    '[Sendex] Queue row was not deleted/pinned after send (may be reclaimed or DB error): id='
                    . $id . ', claim_token=' . $claimToken
                );
            }
            return;
        }

        if (!method_exists($queue, 'remove')) {
            return;
        }

        if ($queue->remove() !== false) {
            return;
        }

        if (self::forceDeleteRowViaSql($queue)) {
            return;
        }

        self::pinClaimAsConsumed($queue);
    }

    /**
     * @param object $xpdo
     * @param int $id
     * @param string $claimToken
     * @return bool|null true deleted, false SQL error, null not deleted/not owned
     */
    private static function deleteRowByToken($xpdo, $id, $claimToken)
    {
        if ($id <= 0 || $claimToken === '' || !method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return null;
        }
        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return null;
        }
        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '') {
            return null;
        }
        $stmt = $connection->prepare(
            'DELETE FROM ' . $table . ' WHERE id = ? AND (claimed_by = ? OR claimed_by IS NULL OR claimed_by = \'\')'
        );
        if (!$stmt) {
            return false;
        }
        if (!$stmt->execute(array($id, $claimToken))) {
            return false;
        }

        if (method_exists($stmt, 'rowCount')) {
            return ((int) $stmt->rowCount() > 0) ? true : null;
        }

        return true;
    }

    /**
     * @param object $xpdo
     * @param int $id
     * @param string $claimToken
     * @return bool
     */
    private static function pinClaimAsConsumedByToken($xpdo, $id, $claimToken)
    {
        if ($id <= 0 || $claimToken === '' || !method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return false;
        }
        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return false;
        }
        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '') {
            return false;
        }
        $stmt = $connection->prepare(
            'UPDATE ' . $table
            . ' SET expires_at = NULL'
            . ' WHERE id = ? AND (claimed_by = ? OR claimed_by IS NULL OR claimed_by = \'\')'
        );
        if (!$stmt || !$stmt->execute(array($id, $claimToken))) {
            return false;
        }

        return !method_exists($stmt, 'rowCount') || (int) $stmt->rowCount() > 0;
    }

    /**
     * @param object $queue
     * @return void
     */
    private static function releaseClaimForRetry($queue, $claimToken = '')
    {
        $claimToken = is_string($claimToken) ? $claimToken : '';
        if ($claimToken !== '') {
            // Token-owned rows must not be released via unscoped ORM save().
            self::forceReleaseClaimViaSql($queue, $claimToken);
            return;
        }

        if (!method_exists($queue, 'toArray') || !method_exists($queue, 'set') || !method_exists($queue, 'save')) {
            return;
        }

        $data = $queue->toArray();
        if (array_key_exists('claimed_at', $data)) {
            $queue->set('claimed_at', null);
        }
        if (array_key_exists('expires_at', $data)) {
            $queue->set('expires_at', null);
        }
        if (array_key_exists('claimed_by', $data)) {
            $queue->set('claimed_by', null);
        }
        if ($queue->save() !== false) {
            return;
        }

        self::forceReleaseClaimViaSql($queue, $claimToken);
    }

    /**
     * @param object $queue
     * @param string $claimToken
     * @return void
     */
    private static function forceReleaseClaimViaSql($queue, $claimToken = '')
    {
        $xpdo = isset($queue->xpdo) ? $queue->xpdo : null;
        if (
            !is_object($xpdo)
            || !method_exists($xpdo, 'getConnection')
            || !method_exists($xpdo, 'getTableName')
        ) {
            return;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return;
        }

        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '') {
            return;
        }

        $claimToken = is_string($claimToken) ? $claimToken : '';
        $id = (int) $queue->get('id');
        if ($claimToken !== '') {
            $stmt = $connection->prepare(
                'UPDATE ' . $table
                . ' SET claimed_at = NULL, claimed_by = NULL, expires_at = NULL'
                . ' WHERE id = ? AND (claimed_by = ? OR claimed_by IS NULL OR claimed_by = \'\')'
            );
            if ($stmt && $stmt->execute(array($id, $claimToken))) {
                return;
            }
            // Fall through to legacy SQL only when schema mismatch is confirmed.
            if (!self::hasLegacySchemaError($stmt, $connection)) {
                return;
            }
        }

        $stmt = $connection->prepare(
            'UPDATE ' . $table . ' SET claimed_at = NULL, expires_at = NULL WHERE id = ?'
        );
        if ($stmt) {
            $stmt->execute(array($id));
        }
    }

    /**
     * @param object $queue
     * @return void
     */
    private static function forceDeleteRowViaSql($queue)
    {
        $xpdo = isset($queue->xpdo) ? $queue->xpdo : null;
        if (
            !is_object($xpdo)
            || !method_exists($xpdo, 'getConnection')
            || !method_exists($xpdo, 'getTableName')
        ) {
            return;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return;
        }

        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '') {
            return;
        }

        $stmt = $connection->prepare('DELETE FROM ' . $table . ' WHERE id = ?');
        if (!$stmt || !$stmt->execute(array((int) $queue->get('id')))) {
            return false;
        }

        return !method_exists($stmt, 'rowCount') || (int) $stmt->rowCount() > 0;
    }

    /**
     * @param object $queue
     * @return void
     */
    private static function pinClaimAsConsumed($queue)
    {
        if (method_exists($queue, 'toArray') && method_exists($queue, 'set') && method_exists($queue, 'save')) {
            $data = $queue->toArray();
            if (array_key_exists('expires_at', $data)) {
                $queue->set('expires_at', null);
            }
            $queue->save();
        }
    }

    /**
     * @param object $queue
     * @return array
     */
    private static function queueSnapshot($queue)
    {
        if (!method_exists($queue, 'toArray')) {
            return array();
        }

        return $queue->toArray();
    }

    /**
     * @param object $xpdo
     * @param array $snapshot
     * @return bool
     */
    private static function requeueFromSnapshot($xpdo, array $snapshot)
    {
        if (empty($snapshot) || !method_exists($xpdo, 'newObject')) {
            self::logRequeueFailure($xpdo, $snapshot, 'empty snapshot or newObject unavailable');

            return false;
        }

        $retrySnapshot = $snapshot;
        unset($retrySnapshot['id']);
        if (array_key_exists('claimed_at', $retrySnapshot)) {
            $retrySnapshot['claimed_at'] = null;
        }
        if (array_key_exists('expires_at', $retrySnapshot)) {
            $retrySnapshot['expires_at'] = null;
        }

        try {
            $again = $xpdo->newObject('sxQueue');
            if (!is_object($again)) {
                self::logRequeueFailure($xpdo, $snapshot, 'newObject returned invalid queue');

                return false;
            }
            $again->fromArray($retrySnapshot, '', true, true);
            if ($again->save() !== false) {
                return true;
            }
            self::logRequeueFailure($xpdo, $snapshot, 'save returned false');
        } catch (Throwable $e) {
            self::logRequeueFailure($xpdo, $snapshot, $e->getMessage());
        }

        return false;
    }

    /**
     * @param object $xpdo
     * @param array $snapshot
     * @param string $reason
     * @return void
     */
    private static function logRequeueFailure($xpdo, array $snapshot, $reason)
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'log')) {
            return;
        }

        $context = array(
            'id' => isset($snapshot['id']) ? (int) $snapshot['id'] : 0,
            'newsletter_id' => isset($snapshot['newsletter_id']) ? (int) $snapshot['newsletter_id'] : 0,
            'subscriber_id' => isset($snapshot['subscriber_id']) ? (int) $snapshot['subscriber_id'] : 0,
            'hash' => isset($snapshot['hash']) ? (string) $snapshot['hash'] : '',
            'email_to' => isset($snapshot['email_to']) ? (string) $snapshot['email_to'] : '',
            'email_subject' => isset($snapshot['email_subject']) ? (string) $snapshot['email_subject'] : '',
        );

        $encoded = json_encode(
            $context,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($encoded === false) {
            $encoded = '[unavailable]';
        }

        $xpdo->log(
            defined('xPDO::LOG_LEVEL_ERROR') ? constant('xPDO::LOG_LEVEL_ERROR') : 3,
            '[Sendex] Failed to requeue message after send failure: ' . $reason
            . ' | context: ' . $encoded
        );
    }

    /**
     * @param object $queue
     * @param object $xpdo
     * @param string $claimToken
     * @return string released|dropped
     */
    private static function releaseOrDropForRetry($queue, $xpdo, $claimToken = '')
    {
        $maxAttempts = self::maxAttempts($xpdo);
        $id = (int) $queue->get('id');
        $attempts = self::readAttempts($xpdo, $queue);
        $claimToken = is_string($claimToken) ? $claimToken : '';

        if ($maxAttempts > 0 && $attempts >= $maxAttempts) {
            self::logMaxAttempts($xpdo, $queue, $attempts, $maxAttempts);
            self::dropClaimedRow($queue, $xpdo, $claimToken);

            return 'dropped';
        }

        $delay = self::backoffSeconds($attempts);
        if (self::releaseClaimWithBackoffSql($xpdo, $id, $delay, $claimToken)) {
            if (method_exists($queue, 'set')) {
                $queue->set('claimed_at', null);
                $queue->set('claimed_by', null);
                // expires_at is computed by the database clock in the SQL above.
            }

            return 'released';
        }

        if ($claimToken !== '') {
            if (method_exists($xpdo, 'log')) {
                $xpdo->log(
                    defined('xPDO::LOG_LEVEL_WARN') ? constant('xPDO::LOG_LEVEL_WARN') : 2,
                    '[Sendex] Queue row was not released after send failure (may be reclaimed or DB error): id='
                    . $id . ', claim_token=' . $claimToken
                );
            }

            return 'released';
        }

        self::releaseClaimForRetry($queue, $claimToken);

        return 'released';
    }

    /**
     * @param object $xpdo
     * @return int
     */
    private static function maxAttempts($xpdo)
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'getOption')) {
            return 5;
        }

        $value = $xpdo->getOption('sendex_queue_max_attempts', null, 5);
        if ($value === '' || $value === null) {
            return 5;
        }

        return max(0, (int) $value);
    }

    /**
     * @param int $attempts
     * @return int
     */
    private static function backoffSeconds($attempts)
    {
        $attempts = max(1, (int) $attempts);

        return min(3600, $attempts * 60);
    }

    /**
     * @param object $xpdo
     * @param object $queue
     * @return int
     */
    private static function readAttempts($xpdo, $queue)
    {
        $id = (int) $queue->get('id');
        $attempts = (int) $queue->get('attempts');

        if (!is_object($xpdo) || !method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return $attempts;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return $attempts;
        }

        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '') {
            return $attempts;
        }

        $stmt = $connection->prepare('SELECT attempts FROM ' . $table . ' WHERE id = ?');
        if (!$stmt || !$stmt->execute(array($id))) {
            return $attempts;
        }

        $row = method_exists($stmt, 'fetch') ? $stmt->fetch() : null;
        if (is_array($row) && array_key_exists('attempts', $row)) {
            return (int) $row['attempts'];
        }

        return $attempts;
    }

    /**
     * @param object $xpdo
     * @param int $id
     * @param int $delaySeconds
     * @param string $claimToken
     * @return bool
     */
    private static function releaseClaimWithBackoffSql($xpdo, $id, $delaySeconds, $claimToken = '')
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return false;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return false;
        }

        $table = (string) $xpdo->getTableName('sxQueue');
        if ($table === '' || $id <= 0) {
            return false;
        }

        $delaySeconds = max(0, (int) $delaySeconds);
        $claimToken = is_string($claimToken) ? $claimToken : '';

        if ($claimToken !== '') {
            $stmt = $connection->prepare(
                'UPDATE ' . $table
                . ' SET claimed_at = NULL, claimed_by = NULL,'
                . ' expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ? SECOND)'
                . ' WHERE id = ? AND (claimed_by = ? OR claimed_by IS NULL OR claimed_by = \'\')'
            );
            if ($stmt && $stmt->execute(array($delaySeconds, $id, $claimToken))) {
                if (method_exists($stmt, 'rowCount') && (int) $stmt->rowCount() === 0) {
                    return false;
                }
                return true;
            }
            // Fall through to legacy SQL only when schema mismatch is confirmed.
            if (!self::hasLegacySchemaError($stmt, $connection)) {
                return false;
            }
        }

        $stmt = $connection->prepare(
            'UPDATE ' . $table
            . ' SET claimed_at = NULL,'
            . ' expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ? SECOND)'
            . ' WHERE id = ?'
        );
        if (!$stmt || !$stmt->execute(array($delaySeconds, $id))) {
            return false;
        }

        return true;
    }

    /**
     * @param object $statement
     * @param object $connection
     * @return bool
     */
    private static function hasLegacySchemaError($statement, $connection)
    {
        $sources = array($statement, $connection);
        foreach ($sources as $source) {
            if (!is_object($source) || !method_exists($source, 'errorInfo')) {
                continue;
            }

            $info = $source->errorInfo();
            $code = isset($info[0]) ? (string) $info[0] : '';
            $message = isset($info[2]) ? strtolower((string) $info[2]) : '';
            if ($code === '42S22' || $code === '42S02') {
                return true;
            }
            if (strpos($message, 'unknown column') !== false || strpos($message, 'no such column') !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param object $xpdo
     * @param object $queue
     * @param int $attempts
     * @param int $maxAttempts
     * @return void
     */
    private static function logMaxAttempts($xpdo, $queue, $attempts, $maxAttempts)
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'log')) {
            return;
        }

        $xpdo->log(
            defined('xPDO::LOG_LEVEL_ERROR') ? constant('xPDO::LOG_LEVEL_ERROR') : 3,
            '[Sendex] Queue item dropped after max attempts: id=' . (int) $queue->get('id')
            . ', attempts=' . (int) $attempts
            . ', max_attempts=' . (int) $maxAttempts
            . ', email_to=' . (string) $queue->get('email_to')
        );
    }
}
