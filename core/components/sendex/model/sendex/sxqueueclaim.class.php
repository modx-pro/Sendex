<?php

/**
 * Atomic claim of a queue row before send (#55, #105).
 *
 * Strategy: UPDATE claimed_at/attempts first, DELETE fallback for legacy schema.
 */
class sxQueueClaim
{
    /**
     * @var int
     */
    private const CLAIM_TTL_SECONDS = 900;

    /**
     * @var string
     */
    private static $queueClass = 'sxQueue';

    /**
     * @var string
     */
    private static $lastStrategy = 'none';

    /**
     * @var string
     */
    private static $lastClaimToken = '';

    /**
     * @param object $xpdo
     * @param int $id
     * @return bool true when this worker owns the row
     */
    public static function tryClaim($xpdo, $id)
    {
        $id = (int) $id;
        self::$lastClaimToken = '';
        if ($id <= 0) {
            self::$lastStrategy = 'none';
            return false;
        }

        $claimed = self::tryAtomicUpdateClaim($xpdo, $id);
        if ($claimed !== null) {
            self::$lastStrategy = 'lease';
            return $claimed;
        }

        $claimed = self::tryAtomicDelete($xpdo, $id);
        if ($claimed !== null) {
            self::$lastStrategy = 'delete';
            return $claimed;
        }

        /** @var object|null $row */
        $row = $xpdo->getObject(self::$queueClass, $id);
        if (!$row) {
            self::$lastStrategy = 'none';
            return false;
        }

        self::$lastStrategy = 'delete';
        return (bool) $row->remove();
    }

    /**
     * SQL condition for a row this worker may claim.
     *
     * A row released after a send failure keeps claimed_at = NULL and gets
     * expires_at = now + backoff, so an unclaimed row is claimable only when
     * expires_at is empty or already past (#254).
     *
     * @return string
     */
    public static function claimableCondition()
    {
        return '((claimed_at IS NULL AND (expires_at IS NULL OR expires_at < CURRENT_TIMESTAMP))'
            . ' OR (expires_at IS NOT NULL AND expires_at < CURRENT_TIMESTAMP))';
    }

    /**
     * @return string
     */
    public static function lastStrategy()
    {
        return self::$lastStrategy;
    }

    /**
     * @return string
     */
    public static function lastClaimToken()
    {
        return self::$lastClaimToken;
    }

    /**
     * @return string
     */
    private static function newClaimToken()
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            return uniqid('sxq_', true);
        }
    }

    /**
     * @param object $xpdo
     * @param int $id
     * @return bool|null true/false when SQL path is available, null when fallback needed
     */
    private static function tryAtomicUpdateClaim($xpdo, $id)
    {
        if (!method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return null;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return null;
        }

        $table = (string) $xpdo->getTableName(self::$queueClass);
        if ($table === '') {
            return null;
        }

        $token = self::newClaimToken();
        $sqlWithOwner = 'UPDATE ' . $table
            . ' SET claimed_at = CURRENT_TIMESTAMP,'
            . ' claimed_by = ?,'
            . ' attempts = attempts + 1,'
            . ' expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ' . self::CLAIM_TTL_SECONDS . ' SECOND)'
            . ' WHERE id = ?'
            . ' AND ' . self::claimableCondition();
        $stmt = $connection->prepare($sqlWithOwner);
        if (!$stmt) {
            // Only fall through when schema mismatch is confirmed.
            if (!self::hasLegacySchemaError(null, $connection)) {
                return false;
            }
        } else {
            if ($stmt->execute(array($token, $id))) {
                $claimed = !method_exists($stmt, 'rowCount') || (int) $stmt->rowCount() > 0;
                if ($claimed) {
                    self::$lastClaimToken = $token;
                }

                return $claimed;
            }
            if (!self::hasLegacySchemaError($stmt, $connection)) {
                return false;
            }
        }

        // Legacy schema without claimed_by.
        $sql = 'UPDATE ' . $table
            . ' SET claimed_at = CURRENT_TIMESTAMP,'
            . ' attempts = attempts + 1,'
            . ' expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ' . self::CLAIM_TTL_SECONDS . ' SECOND)'
            . ' WHERE id = ?'
            . ' AND ' . self::claimableCondition();
        $stmt = $connection->prepare($sql);
        if (!$stmt) {
            return null;
        }
        if (!$stmt->execute(array($id))) {
            if (self::hasLegacySchemaError($stmt, $connection)) {
                return null;
            }
            return false;
        }

        if (!method_exists($stmt, 'rowCount')) {
            return true;
        }

        return (int) $stmt->rowCount() > 0;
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
     * @param int $id
     * @return bool|null true/false when SQL path is available, null when fallback needed
     */
    private static function tryAtomicDelete($xpdo, $id)
    {
        if (!method_exists($xpdo, 'getConnection') || !method_exists($xpdo, 'getTableName')) {
            return null;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return null;
        }

        $table = (string) $xpdo->getTableName(self::$queueClass);
        if ($table === '') {
            return null;
        }

        $stmt = $connection->prepare('DELETE FROM ' . $table . ' WHERE id = ?');
        if (!$stmt || !$stmt->execute(array($id))) {
            return false;
        }

        if (!method_exists($stmt, 'rowCount')) {
            return true;
        }

        return (int) $stmt->rowCount() > 0;
    }
}
