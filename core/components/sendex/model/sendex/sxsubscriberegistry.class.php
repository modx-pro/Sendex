<?php

require_once dirname(__FILE__) . '/sxsubscribermatch.class.php';

/**
 * Subscribe confirm hashes in modDbRegister (/sendex/subscribe/).
 */
class sxSubscribeRegistry
{
    const PATH_PREFIX = '/sendex/subscribe/';
    const DEFAULT_TTL = 1800;
    const EXPIRES_KEY = '_expires';
    const RATE_LIMIT_PREFIX = 'rate:';

    /**
     * @param object $xpdo
     * @param string $hash
     * @param array $entry
     * @param int $ttl
     * @return bool
     */
    public static function store($xpdo, $hash, array $entry, $ttl = self::DEFAULT_TTL)
    {
        $instance = self::register($xpdo);
        if (!$instance) {
            return false;
        }

        $ttl = (int) $ttl;
        if ($ttl < 1) {
            $ttl = self::DEFAULT_TTL;
        }

        $entry[self::EXPIRES_KEY] = time() + $ttl;

        $instance->connect();
        $instance->subscribe(self::PATH_PREFIX);
        $instance->send(
            self::PATH_PREFIX,
            array(
                $hash => $entry,
            ),
            array('ttl' => $ttl)
        );

        return true;
    }

    /**
     * @param object $xpdo
     * @param string $hash
     * @return array|null
     */
    public static function consume($xpdo, $hash)
    {
        $instance = self::register($xpdo);
        if (!$instance) {
            return null;
        }

        $instance->connect();
        $instance->subscribe(self::PATH_PREFIX . $hash);

        $messages = $instance->read(array('poll_limit' => 1));
        if (empty($messages[0])) {
            return null;
        }

        $entry = reset($messages);

        return is_array($entry) ? $entry : null;
    }

    /**
     * Re-store after a failed confirm; keeps remaining TTL from entry meta.
     *
     * @param object $xpdo
     * @param string $hash
     * @param array $entry
     * @return bool
     */
    public static function restore($xpdo, $hash, array $entry)
    {
        $ttl = self::remainingTtl($entry);
        unset($entry[self::EXPIRES_KEY]);

        return self::store($xpdo, $hash, $entry, $ttl);
    }

    /**
     * @param array $entry
     * @return int
     */
    public static function remainingTtl(array $entry)
    {
        if (!isset($entry[self::EXPIRES_KEY])) {
            return self::DEFAULT_TTL;
        }

        $left = (int) $entry[self::EXPIRES_KEY] - time();

        return $left > 0 ? $left : 1;
    }

    /**
     * @param object $xpdo
     * @param string $email
     * @param int $window
     * @param int $newsletterId
     * @return bool
     */
    public static function isConfirmRateLimited($xpdo, $email, $window, $newsletterId = 0)
    {
        $window = (int) $window;
        if ($window < 1) {
            return false;
        }

        $key = self::rateLimitKey($email, $newsletterId);
        $entry = self::consume($xpdo, $key);
        if ($entry === null) {
            return false;
        }

        $ttl = self::remainingTtl($entry);
        self::restore($xpdo, $key, $entry);

        return $ttl > 0;
    }

    /**
     * @param object $xpdo
     * @param string $email
     * @param int $window
     * @param int $newsletterId
     * @return bool
     */
    public static function touchConfirmRateLimit($xpdo, $email, $window, $newsletterId = 0)
    {
        $window = (int) $window;
        if ($window < 1) {
            return true;
        }

        return self::store(
            $xpdo,
            self::rateLimitKey($email, $newsletterId),
            array(
                'email' => sxSubscriberMatch::normalizeEmail($email),
                'type' => 'confirm_limit',
            ),
            $window
        );
    }

    /**
     * Best-effort lock: deny when an active window exists, otherwise create it.
     *
     * The key is per newsletter, so subscribing to another newsletter is not
     * blocked. An optional IP window limits one address range (#181).
     *
     * @param object $xpdo
     * @param string $email
     * @param int $window
     * @param int $newsletterId
     * @param string $ip
     * @return bool
     */
    public static function claimConfirmRateLimit($xpdo, $email, $window, $newsletterId = 0, $ip = '')
    {
        $window = (int) $window;
        if ($window < 1) {
            return true;
        }

        $lockHandle = self::openRateLimitLock($email, $newsletterId);
        if ($lockHandle && function_exists('flock')) {
            if (!flock($lockHandle, LOCK_EX)) {
                fclose($lockHandle);
                $lockHandle = null;
            }
        }

        $allowed = !self::isConfirmRateLimited($xpdo, $email, $window, $newsletterId);
        if ($allowed && $ip !== '') {
            $allowed = !self::isIpRateLimited($xpdo, $ip, $window);
        }
        if ($allowed) {
            $allowed = self::touchConfirmRateLimit($xpdo, $email, $window, $newsletterId);
            if ($allowed && $ip !== '') {
                self::touchIpRateLimit($xpdo, $ip, $window);
            }
        }

        if ($lockHandle && function_exists('flock')) {
            flock($lockHandle, LOCK_UN);
            fclose($lockHandle);
        }

        return $allowed;
    }

    /**
     * Allow immediate retry after transient send failures.
     *
     * @param object $xpdo
     * @param string $email
     * @param int $newsletterId
     * @return void
     */
    public static function releaseConfirmRateLimit($xpdo, $email, $newsletterId = 0)
    {
        self::consume($xpdo, self::rateLimitKey($email, $newsletterId));
    }

    /**
     * @param object $xpdo
     * @param string $ip
     * @param int $window
     * @return bool
     */
    protected static function isIpRateLimited($xpdo, $ip, $window)
    {
        $key = self::ipRateLimitKey($ip);
        $entry = self::consume($xpdo, $key);
        if ($entry === null) {
            return false;
        }
        $ttl = self::remainingTtl($entry);
        self::restore($xpdo, $key, $entry);

        return $ttl > 0;
    }

    /**
     * @param object $xpdo
     * @param string $ip
     * @param int $window
     * @return bool
     */
    protected static function touchIpRateLimit($xpdo, $ip, $window)
    {
        return self::store(
            $xpdo,
            self::ipRateLimitKey($ip),
            array('ip' => $ip, 'type' => 'confirm_ip_limit'),
            (int) $window
        );
    }

    /**
     * @param object $xpdo
     * @return object|null
     */
    private static function register($xpdo)
    {
        $registry = sxModxCompat::getRegistry($xpdo);
        if (!$registry) {
            return null;
        }

        return $registry->getRegister('user', 'registry.modDbRegister');
    }

    /**
     * @param string $email
     * @param int $newsletterId
     * @return string
     */
    private static function rateLimitKey($email, $newsletterId = 0)
    {
        return self::RATE_LIMIT_PREFIX
            . sha1((int) $newsletterId . '|' . strtolower(trim((string) $email)));
    }

    /**
     * @param string $ip
     * @return string
     */
    private static function ipRateLimitKey($ip)
    {
        return self::RATE_LIMIT_PREFIX . 'ip:' . sha1(trim((string) $ip));
    }

    /**
     * @param string $email
     * @param int $newsletterId
     * @return resource|false
     */
    private static function openRateLimitLock($email, $newsletterId = 0)
    {
        if (!function_exists('sys_get_temp_dir') || !function_exists('fopen')) {
            return false;
        }

        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . 'sendex-confirm-'
            . sha1((int) $newsletterId . '|' . strtolower(trim((string) $email)))
            . '.lock';

        return @fopen($path, 'c');
    }
}
