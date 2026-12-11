<?php

require_once dirname(__FILE__) . '/sxsubscribermatch.class.php';

/**
 * Subscribe confirm hashes in modDbRegister (/sendex/subscribe/).
 */
class sxSubscribeRegistry
{
    const PATH_PREFIX = '/sendex/subscribe/';
    const FLASH_PREFIX = '/sendex/flash/';
    const DEFAULT_TTL = 1800;
    const EXPIRES_KEY = '_expires';
    const RATE_LIMIT_PREFIX = 'rate:';

    /**
     * Owner token of the most recent successful claim in this request (#271),
     * mirroring sxQueueClaim::lastClaimToken(). Lets release() tell its own
     * window entries from a successor's instead of deleting blindly.
     *
     * @var string
     */
    private static $lastClaimToken = '';

    /**
     * @param object $xpdo
     * @param string $hash
     * @param array $entry
     * @param int $ttl
     * @return bool
     */
    public static function store($xpdo, $hash, array $entry, $ttl = self::DEFAULT_TTL)
    {
        return self::storeAt($xpdo, self::PATH_PREFIX, $hash, $entry, $ttl);
    }

    /**
     * @param object $xpdo
     * @param string $hash
     * @return array|null
     */
    public static function consume($xpdo, $hash)
    {
        return self::consumeAt($xpdo, self::PATH_PREFIX, $hash);
    }

    /**
     * Remember a one-time PRG flash nonce (#239).
     *
     * @param object $xpdo
     * @param string $nonce
     * @param int $ttl
     * @return bool
     */
    public static function storeFlash($xpdo, $nonce, $ttl)
    {
        return self::storeAt($xpdo, self::FLASH_PREFIX, $nonce, array('type' => 'flash'), $ttl);
    }

    /**
     * Consume a flash nonce; the second call with the same nonce returns null (#239).
     *
     * @param object $xpdo
     * @param string $nonce
     * @return array|null
     */
    public static function consumeFlash($xpdo, $nonce)
    {
        return self::consumeAt($xpdo, self::FLASH_PREFIX, $nonce);
    }

    /**
     * @param object $xpdo
     * @param string $path
     * @param string $hash
     * @param array $entry
     * @param int $ttl
     * @return bool
     */
    private static function storeAt($xpdo, $path, $hash, array $entry, $ttl)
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
        $instance->subscribe($path);
        $sent = $instance->send(
            $path,
            array(
                $hash => $entry,
            ),
            array('ttl' => $ttl)
        );

        // modDbRegister::send() reports failure with false (see the real
        // implementation's boolean return); anything else counts as
        // recorded. Reporting unconditional success issued tokens whose
        // nonce was never persisted and that restore() would always
        // reject (#272).
        return $sent !== false;
    }

    /**
     * @param object $xpdo
     * @param string $path
     * @param string $hash
     * @return array|null
     */
    private static function consumeAt($xpdo, $path, $hash)
    {
        $instance = self::register($xpdo);
        if (!$instance) {
            return null;
        }

        // modDbRegister::read() SELECTs the row and only then deletes it:
        // without serialization, parallel requests presenting the same
        // hash/nonce can both pass the read and replay it (flash nonce
        // #239 was only sequentially single-use, #272). A per-key flock
        // serializes consumers of the same key on this host, the same
        // best-effort pattern as the rate-limit locks above; cross-host
        // consumers share the DB but not the filesystem and keep the
        // pre-existing window.
        $lock = self::acquireConsumeLock($path . $hash);
        try {
            $instance->connect();
            $instance->subscribe($path . $hash);

            $messages = $instance->read(array('poll_limit' => 1));
            if (empty($messages[0])) {
                return null;
            }

            $entry = reset($messages);

            return is_array($entry) ? $entry : null;
        } finally {
            self::releaseConsumeLock($lock);
        }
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
        self::restoreEntry($xpdo, $key, $entry);

        return $ttl > 0;
    }

    /**
     * @param object $xpdo
     * @param string $email
     * @param int $window
     * @param int $newsletterId
     * @param string $owner claim owner token; empty for direct touches
     * @return bool
     */
    public static function touchConfirmRateLimit($xpdo, $email, $window, $newsletterId = 0, $owner = '')
    {
        $window = (int) $window;
        if ($window < 1) {
            return true;
        }

        $entry = array(
            'email' => sxSubscriberMatch::normalizeEmail($email),
            'type' => 'confirm_limit',
        );
        if ((string) $owner !== '') {
            $entry['owner'] = (string) $owner;
        }

        return self::store(
            $xpdo,
            self::rateLimitKey($email, $newsletterId),
            $entry,
            $window
        );
    }

    /**
     * Best-effort lock: deny when an active window exists, otherwise create it.
     *
     * The keys are per newsletter, so subscribing to another newsletter is not
     * blocked. An optional IP window limits one address range (#181). Both
     * locks are taken in a fixed order (address, then IP) so parallel claims
     * serialize without deadlocking (#248).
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
        self::$lastClaimToken = '';
        if ($window < 1) {
            return true;
        }

        $ip = trim((string) $ip);
        $locks = self::acquireRateLimitLocks($email, $newsletterId, $ip);

        $allowed = !self::isConfirmRateLimited($xpdo, $email, $window, $newsletterId);
        if ($allowed && $ip !== '') {
            $allowed = !self::isIpRateLimited($xpdo, $ip, $window, $newsletterId);
        }
        if ($allowed) {
            $owner = self::newClaimOwnerToken();
            $allowed = self::touchConfirmRateLimit($xpdo, $email, $window, $newsletterId, $owner);
            if ($allowed && $ip !== '') {
                $allowed = self::touchIpRateLimit($xpdo, $ip, $window, $newsletterId, $owner);
                if (!$allowed) {
                    // Roll back the email window: a failed IP touch must not
                    // burn the caller's window or leave a claim without its
                    // IP half (#307).
                    self::consume($xpdo, self::rateLimitKey($email, $newsletterId));
                }
            }
            if ($allowed) {
                self::$lastClaimToken = $owner;
            }
        }

        self::releaseRateLimitLocks($locks);

        return $allowed;
    }

    /**
     * Owner token minted by the last successful claim in this request (#271).
     *
     * @return string
     */
    public static function lastClaimToken()
    {
        return self::$lastClaimToken;
    }

    /**
     * @return string
     */
    private static function newClaimOwnerToken()
    {
        try {
            return bin2hex(random_bytes(16));
        } catch (Throwable $e) {
            return uniqid('sec_', true);
        }
    }

    /**
     * Allow immediate retry after transient send failures.
     *
     * Takes the same locks as claim() (#271): a release interleaving with a
     * concurrent claim's consume/restore used to resurrect the released
     * entry, and a late release deleted a successor's fresh entry. With an
     * owner token only entries minted by that claim are removed; anything
     * else under the keys is restored untouched. An empty owner keeps the
     * legacy unconditional consume for entries minted before this change.
     *
     * @param object $xpdo
     * @param string $email
     * @param int $newsletterId
     * @param string $ip
     * @param string $owner
     * @return void
     */
    public static function releaseConfirmRateLimit($xpdo, $email, $newsletterId = 0, $ip = '', $owner = '')
    {
        $ip = trim((string) $ip);
        $locks = self::acquireRateLimitLocks($email, $newsletterId, $ip);

        self::releaseRateLimitEntry($xpdo, self::rateLimitKey($email, $newsletterId), (string) $owner);
        if ($ip !== '') {
            self::releaseRateLimitEntry($xpdo, self::ipRateLimitKey($ip, $newsletterId), (string) $owner);
        }

        self::releaseRateLimitLocks($locks);
    }

    /**
     * Re-store a consumed entry, retrying once on registry failure (#307):
     * a single transient send() failure must not silently drop a live
     * rate-limit window (or a successor's entry a foreign release read).
     *
     * @param object $xpdo
     * @param string $key
     * @param array $entry
     * @return bool
     */
    public static function restoreEntry($xpdo, $key, array $entry)
    {
        if (self::restore($xpdo, $key, $entry)) {
            return true;
        }
        if (self::restore($xpdo, $key, $entry)) {
            return true;
        }
        if (is_object($xpdo) && method_exists($xpdo, 'log')) {
            $xpdo->log(
                modX::LOG_LEVEL_ERROR,
                '[Sendex] Could not restore registry entry "' . $key . '"; the window/entry is lost.'
            );
        }

        return false;
    }

    /**
     * Delete one window entry only if it belongs to the claiming owner.
     *
     * @param object $xpdo
     * @param string $key
     * @param string $owner
     * @return void
     */
    private static function releaseRateLimitEntry($xpdo, $key, $owner)
    {
        $entry = self::consume($xpdo, $key);
        if ($entry === null) {
            return;
        }
        $entryOwner = isset($entry['owner']) ? (string) $entry['owner'] : null;
        $isLegacyPair = ($entryOwner === null && $owner === '');
        if ($entryOwner !== $owner && !$isLegacyPair) {
            // Owned by a successor (or a legacy entry released with a token
            // it cannot prove): put it back untouched. Only a matching pair
            // deletes — an empty-owner release never removes an owned entry,
            // e.g. when this request claimed with window=0 (#271 review).
            self::restoreEntry($xpdo, $key, $entry);

            return;
        }
        // Exact owner match (including legacy ownerless entry + empty owner).
    }

    /**
     * @param object $xpdo
     * @param string $ip
     * @param int $window
     * @param int $newsletterId
     * @return bool
     */
    protected static function isIpRateLimited($xpdo, $ip, $window, $newsletterId = 0)
    {
        $key = self::ipRateLimitKey($ip, $newsletterId);
        $entry = self::consume($xpdo, $key);
        if ($entry === null) {
            return false;
        }
        $ttl = self::remainingTtl($entry);
        self::restoreEntry($xpdo, $key, $entry);

        return $ttl > 0;
    }

    /**
     * @param object $xpdo
     * @param string $ip
     * @param int $window
     * @param int $newsletterId
     * @param string $owner claim owner token; empty for direct touches
     * @return bool
     */
    protected static function touchIpRateLimit($xpdo, $ip, $window, $newsletterId = 0, $owner = '')
    {
        $entry = array('ip' => $ip, 'type' => 'confirm_ip_limit');
        if ((string) $owner !== '') {
            $entry['owner'] = (string) $owner;
        }

        return self::store(
            $xpdo,
            self::ipRateLimitKey($ip, $newsletterId),
            $entry,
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
     * @param int $newsletterId
     * @return string
     */
    private static function ipRateLimitKey($ip, $newsletterId = 0)
    {
        return self::RATE_LIMIT_PREFIX
            . 'ip:'
            . sha1((int) $newsletterId . '|' . trim((string) $ip));
    }

    /**
     * Lock keys in acquisition order: address first, then IP.
     *
     * A fixed order means two parallel claims can never wait on each other's
     * locks. The IP key is shared by every address from that IP, so the
     * check-then-write of the IP window cannot be bypassed in parallel (#248).
     *
     * @param string $email
     * @param int $newsletterId
     * @param string $ip
     * @return array<int,string>
     */
    private static function rateLimitLockKeys($email, $newsletterId = 0, $ip = '')
    {
        $keys = array(
            'email:' . (int) $newsletterId . '|' . strtolower(trim((string) $email)),
        );

        $ip = trim((string) $ip);
        if ($ip !== '') {
            $keys[] = 'ip:' . (int) $newsletterId . '|' . $ip;
        }

        return $keys;
    }

    /**
     * @param string $email
     * @param int $newsletterId
     * @param string $ip
     * @return array<int,resource>
     */
    private static function acquireRateLimitLocks($email, $newsletterId = 0, $ip = '')
    {
        $locks = array();
        foreach (self::rateLimitLockKeys($email, $newsletterId, $ip) as $key) {
            $handle = self::lockFile('sendex-confirm-', $key);
            if ($handle) {
                $locks[] = $handle;
            }
        }

        return $locks;
    }

    /**
     * @param array<int,resource> $locks
     * @return void
     */
    private static function releaseRateLimitLocks(array $locks)
    {
        foreach (array_reverse($locks) as $handle) {
            self::unlockFile($handle);
        }
    }

    /**
     * @param string $key
     * @param string $prefix
     * @return resource|false
     */
    private static function openLockFile($key, $prefix)
    {
        if (!function_exists('sys_get_temp_dir') || !function_exists('fopen')) {
            return false;
        }

        $path = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . $prefix
            . sha1((string) $key)
            . '.lock';

        return @fopen($path, 'c');
    }

    /**
     * Open and exclusively lock a temp lock file.
     *
     * @param string $prefix
     * @param string $key
     * @return resource|false
     */
    private static function lockFile($prefix, $key)
    {
        $handle = self::openLockFile($key, $prefix);
        if (!$handle) {
            return false;
        }
        if (function_exists('flock') && !flock($handle, LOCK_EX)) {
            fclose($handle);

            return false;
        }

        return $handle;
    }

    /**
     * @param resource|false $handle
     * @return void
     */
    private static function unlockFile($handle)
    {
        if ($handle) {
            if (function_exists('flock')) {
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }

    /**
     * Best-effort exclusive lock for one registry key (#272).
     *
     * @param string $key
     * @return resource|false
     */
    private static function acquireConsumeLock($key)
    {
        return self::lockFile('sendex-consume-', $key);
    }

    /**
     * @param resource|false $handle
     * @return void
     */
    private static function releaseConsumeLock($handle)
    {
        self::unlockFile($handle);
    }
}
