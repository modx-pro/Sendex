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
        $snapshot = self::queueSnapshot($queue);

        $result = call_user_func($sendMail, $queue);
        if ($result === true) {
            if ($claimStrategy === 'lease') {
                self::dropQueueRow($queue);
            }
            return true;
        }

        // Plugin skip or soft abort: consume queue row, no retry.
        if ($result === false) {
            if ($claimStrategy === 'lease') {
                self::dropQueueRow($queue);
            }
            return false;
        }

        $requeueFailed = false;
        $droppedByLimit = false;
        if ($claimStrategy === 'lease') {
            $releaseResult = self::releaseOrDropForRetry($queue, $xpdo);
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
     * @param object $queue
     * @return void
     */
    private static function dropQueueRow($queue)
    {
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
     * @param object $queue
     * @return void
     */
    private static function releaseClaimForRetry($queue)
    {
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
        if ($queue->save() !== false) {
            return;
        }

        self::forceReleaseClaimViaSql($queue);
    }

    /**
     * @param object $queue
     * @return void
     */
    private static function forceReleaseClaimViaSql($queue)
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

        $stmt = $connection->prepare(
            'UPDATE ' . $table . ' SET claimed_at = NULL, expires_at = NULL WHERE id = ?'
        );
        if ($stmt) {
            $stmt->execute(array((int) $queue->get('id')));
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
     * @return string released|dropped
     */
    private static function releaseOrDropForRetry($queue, $xpdo)
    {
        $maxAttempts = self::maxAttempts($xpdo);
        $id = (int) $queue->get('id');
        $attempts = self::readAttempts($xpdo, $queue);

        if ($maxAttempts > 0 && $attempts >= $maxAttempts) {
            self::logMaxAttempts($xpdo, $queue, $attempts, $maxAttempts);
            self::dropQueueRow($queue);

            return 'dropped';
        }

        $delay = self::backoffSeconds($attempts);
        if (self::releaseClaimWithBackoffSql($xpdo, $id, $delay)) {
            if (method_exists($queue, 'set')) {
                $queue->set('claimed_at', null);
                $queue->set('expires_at', date('Y-m-d H:i:s', time() + $delay));
            }

            return 'released';
        }

        self::releaseClaimForRetry($queue);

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
     * @return bool
     */
    private static function releaseClaimWithBackoffSql($xpdo, $id, $delaySeconds)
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
        $expiresAt = date('Y-m-d H:i:s', time() + $delaySeconds);
        $stmt = $connection->prepare(
            'UPDATE ' . $table . ' SET claimed_at = NULL, expires_at = ? WHERE id = ?'
        );
        if (!$stmt || !$stmt->execute(array($expiresAt, $id))) {
            return false;
        }

        return true;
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
