<?php

/**
 * Ensures queue claim/retry columns exist when Phinx did not run (#105).
 *
 * Protects mgr/cron from xPDO SELECT failures on claimed_at/attempts/expires_at.
 */
class sxQueueSchema
{
    /**
     * @var bool
     */
    private static $ensured = false;

    /**
     * @var string
     */
    private static $queueClass = 'sxQueue';

    /**
     * @var string
     */
    private static $cacheKey = 'queue_schema_claim_fields_v2';

    /**
     * @var string
     */
    private static $cacheNamespace = 'sendex';

    /**
     * Reset once-per-process guard (unit tests only).
     *
     * @return void
     */
    public static function resetEnsured()
    {
        self::$ensured = false;
    }

    /**
     * Clear cached ensure flag (install/upgrade or explicit invalidation).
     *
     * @param object $xpdo
     * @return void
     */
    public static function clearCache($xpdo)
    {
        self::$ensured = false;

        try {
            $cacheManager = self::getCacheManager($xpdo);
            if (!$cacheManager) {
                return;
            }

            $options = self::getCacheOptions();
            $deleted = true;
            if (method_exists($cacheManager, 'delete')) {
                $deleted = $cacheManager->delete(self::$cacheKey, $options) !== false;
            }

            if (!$deleted) {
                self::logCacheErrorMessage(
                    $xpdo,
                    'clear queue schema cache',
                    'cache delete returned false'
                );
                self::setCacheSentinel($cacheManager, $options);
            }
        } catch (Throwable $e) {
            self::logCacheError($xpdo, 'clear queue schema cache', $e);
            try {
                $cacheManager = self::getCacheManager($xpdo);
                if ($cacheManager) {
                    self::setCacheSentinel($cacheManager, self::getCacheOptions());
                }
            } catch (Throwable $ignored) {
                // Safety path: next ensure call will re-probe when cache read fails.
            }
        }
    }

    /**
     * @param object $xpdo
     * @return void
     */
    private static function markEnsured($xpdo)
    {
        self::$ensured = true;
        self::setCached($xpdo);
    }

    /**
     * @param object $xpdo
     * @return bool
     */
    private static function getCached($xpdo)
    {
        try {
            $cacheManager = self::getCacheManager($xpdo);
            if (!$cacheManager || !method_exists($cacheManager, 'get')) {
                return false;
            }

            $value = $cacheManager->get(self::$cacheKey, self::getCacheOptions());

            return !empty($value);
        } catch (Throwable $e) {
            self::logCacheError($xpdo, 'read queue schema cache', $e);

            return false;
        }
    }

    /**
     * @param object $xpdo
     * @return void
     */
    private static function setCached($xpdo)
    {
        try {
            $cacheManager = self::getCacheManager($xpdo);
            if (!$cacheManager || !method_exists($cacheManager, 'set')) {
                return;
            }

            // MODX 2/3 cache managers take $var by reference.
            $value = true;
            $cacheManager->set(self::$cacheKey, $value, 0, self::getCacheOptions());
        } catch (Throwable $e) {
            self::logCacheError($xpdo, 'write queue schema cache', $e);
        }
    }

    /**
     * @param object $xpdo
     * @return object|null
     */
    private static function getCacheManager($xpdo)
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'getCacheManager')) {
            return null;
        }

        $cacheManager = $xpdo->getCacheManager();
        if (is_object($cacheManager)) {
            return $cacheManager;
        }

        if (isset($xpdo->cacheManager) && is_object($xpdo->cacheManager)) {
            return $xpdo->cacheManager;
        }

        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private static function getCacheOptions()
    {
        $options = array();
        if (defined('xPDO::OPT_CACHE_KEY')) {
            $options[constant('xPDO::OPT_CACHE_KEY')] = self::$cacheNamespace;
        } else {
            $options['cache_key'] = self::$cacheNamespace;
        }

        return $options;
    }

    /**
     * @param object $xpdo
     * @param string $action
     * @param Throwable $e
     * @return void
     */
    private static function logCacheError($xpdo, $action, $e)
    {
        self::logCacheErrorMessage($xpdo, $action, $e->getMessage());
    }

    /**
     * @param object $xpdo
     * @param string $action
     * @param string $message
     * @return void
     */
    private static function logCacheErrorMessage($xpdo, $action, $message)
    {
        if (!is_object($xpdo) || !method_exists($xpdo, 'log')) {
            return;
        }

        $level = defined('modX::LOG_LEVEL_WARN') ? constant('modX::LOG_LEVEL_WARN') : 2;
        $xpdo->log(
            $level,
            '[Sendex] Failed to ' . $action . ': ' . $message
        );
    }

    /**
     * @param object $cacheManager
     * @param array<string,mixed> $options
     * @return void
     */
    private static function setCacheSentinel($cacheManager, array $options)
    {
        if (!is_object($cacheManager) || !method_exists($cacheManager, 'set')) {
            return;
        }

        try {
            // MODX 2/3 cache managers take $var by reference.
            $value = false;
            $cacheManager->set(self::$cacheKey, $value, 0, $options);
        } catch (Throwable $e) {
            // Safety path: next ensure call will re-probe when cache read fails.
        }
    }

    /**
     * @param object $xpdo
     * @return bool true when schema is ready (or already ensured)
     */
    public static function ensureClaimFields($xpdo)
    {
        if (self::$ensured) {
            return true;
        }

        if (self::getCached($xpdo)) {
            self::$ensured = true;

            return true;
        }

        if (!is_object($xpdo) || !method_exists($xpdo, 'getTableName')) {
            return false;
        }

        $table = (string) $xpdo->getTableName(self::$queueClass);
        if ($table === '') {
            return false;
        }

        $columns = self::listColumns($xpdo, $table);
        if ($columns === null) {
            return false;
        }

        $alters = array();
        if (!isset($columns['claimed_at'])) {
            $alters[] = 'ADD COLUMN `claimed_at` TIMESTAMP NULL DEFAULT NULL';
        }
        if (!isset($columns['claimed_by'])) {
            $alters[] = "ADD COLUMN `claimed_by` VARCHAR(36) NULL DEFAULT ''";
        }
        if (!isset($columns['attempts'])) {
            $alters[] = 'ADD COLUMN `attempts` INT(10) UNSIGNED NOT NULL DEFAULT 0';
        }
        if (!isset($columns['expires_at'])) {
            $alters[] = 'ADD COLUMN `expires_at` TIMESTAMP NULL DEFAULT NULL';
        }

        if ($alters === array()) {
            self::markEnsured($xpdo);

            return true;
        }

        $sql = 'ALTER TABLE ' . $table . ' ' . implode(', ', $alters);
        $stmt = self::prepare($xpdo, $sql);
        if (!$stmt || !$stmt->execute()) {
            // Concurrent bootstrap may add the same columns first.
            $retry = self::listColumns($xpdo, $table);
            if (
                is_array($retry)
                && isset($retry['claimed_at'], $retry['claimed_by'], $retry['attempts'], $retry['expires_at'])
            ) {
                self::markEnsured($xpdo);

                return true;
            }

            if (method_exists($xpdo, 'log')) {
                $xpdo->log(
                    defined('xPDO::LOG_LEVEL_ERROR') ? constant('xPDO::LOG_LEVEL_ERROR') : 0,
                    '[Sendex] Failed to ensure queue claim columns: ' . $sql
                );
            }

            return false;
        }

        self::markEnsured($xpdo);

        return true;
    }

    /**
     * @param object $xpdo
     * @param string $sql
     * @return object|false|null
     */
    private static function prepare($xpdo, $sql)
    {
        if (method_exists($xpdo, 'prepare')) {
            return $xpdo->prepare($sql);
        }

        if (!method_exists($xpdo, 'getConnection')) {
            return null;
        }

        $connection = $xpdo->getConnection();
        if (!is_object($connection) || !method_exists($connection, 'prepare')) {
            return null;
        }

        return $connection->prepare($sql);
    }

    /**
     * @param object $xpdo
     * @param string $table
     * @return array<string,true>|null
     */
    private static function listColumns($xpdo, $table)
    {
        $stmt = self::prepare($xpdo, 'SHOW COLUMNS FROM ' . $table);
        if (!$stmt || !$stmt->execute()) {
            return null;
        }

        if (!method_exists($stmt, 'fetchAll')) {
            return null;
        }

        $rows = $stmt->fetchAll();
        if (!is_array($rows)) {
            return null;
        }

        $columns = array();
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $name = '';
            if (isset($row['Field'])) {
                $name = (string) $row['Field'];
            } elseif (isset($row[0])) {
                $name = (string) $row[0];
            }
            if ($name !== '') {
                $columns[strtolower($name)] = true;
            }
        }

        return $columns;
    }
}
