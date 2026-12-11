<?php

/**
 * Frontend CSRF helper for subscribe/unsubscribe forms.
 */
class sxSubscribeCsrf
{
    public const SESSION_KEY = 'sendex_csrf_token';
    public const COOKIE_KEY = 'sendex_csrf_cookie';

    /** @var array<string,bool> */
    protected static $logged = array();

    /**
     * Cookie token issued in this request (#270).
     *
     * setcookie() does not update $_COOKIE, so without this cache every
     * widget on the same page would mint a different token and overwrite
     * the Set-Cookie header — only the last widget's form would validate
     * on the visitor's first request.
     *
     * @var string|null
     */
    protected static $cookieToken = null;

    /**
     * @param object $modx
     * @param array $scriptProperties
     * @return bool
     */
    public static function isRequired($modx, array $scriptProperties = array())
    {
        // An empty packaged default means "use the system setting", not "override with true".
        if (isset($scriptProperties['csrfProtect']) && $scriptProperties['csrfProtect'] !== '') {
            return self::parseBool($scriptProperties['csrfProtect']);
        }

        return self::parseBool($modx->getOption('sendex_csrf_protect', null, true));
    }

    /**
     * Session-backed token when possible; signed double-submit cookie otherwise (#165).
     *
     * @param object|null $modx
     * @return string
     */
    public static function token($modx = null)
    {
        if (static::sessionActive()) {
            $token = static::currentSessionToken();
            if ($token === '') {
                $token = bin2hex(random_bytes(16));
                $_SESSION[self::SESSION_KEY] = $token;
            }

            return $token;
        }

        static::logOnce(
            'session',
            modX::LOG_LEVEL_WARN,
            '[Sendex] PHP session is not active; guest CSRF uses a signed double-submit cookie.',
            $modx
        );

        // Reuse only if the cached token validates under the current
        // signing key: a later call under a different site/context must
        // not receive the first context's token (#270 review).
        if (static::$cookieToken !== null && static::isValidCookie(static::$cookieToken, $modx)) {
            return static::$cookieToken;
        }

        $cookie = static::readCookie(self::COOKIE_KEY);
        if ($cookie !== '' && static::isValidCookie($cookie, $modx)) {
            static::$cookieToken = $cookie;

            return $cookie;
        }

        $nonce = bin2hex(random_bytes(16));
        $signature = static::sign($nonce, $modx);
        if ($signature === '') {
            return '';
        }

        $token = static::encodeToken($nonce, $signature);
        if (static::writeCookie(self::COOKIE_KEY, $token, $modx)) {
            static::$cookieToken = $token;
        } else {
            static::logOnce(
                'cookie',
                modX::LOG_LEVEL_ERROR,
                '[Sendex] Could not write the CSRF cookie; guest forms will reject submissions.',
                $modx
            );
        }

        return $token;
    }

    /**
     * @param string|null $value
     * @param object|null $modx
     * @return bool
     */
    public static function isValid($value, $modx = null)
    {
        $value = is_string($value) ? $value : '';
        if ($value === '') {
            return false;
        }

        if (static::sessionActive()) {
            $sessionToken = static::currentSessionToken();
            if ($sessionToken !== '' && hash_equals($sessionToken, $value)) {
                return true;
            }
        }

        $cookie = static::readCookie(self::COOKIE_KEY);
        if ($cookie === '' || !static::isValidCookie($cookie, $modx)) {
            return false;
        }

        return hash_equals($cookie, $value);
    }

    /**
     * @return string
     */
    protected static function currentSessionToken()
    {
        return isset($_SESSION[self::SESSION_KEY]) && is_string($_SESSION[self::SESSION_KEY])
            ? $_SESSION[self::SESSION_KEY]
            : '';
    }

    /**
     * @return bool
     */
    protected static function sessionActive()
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }

    /**
     * @param string $name
     * @return string
     */
    protected static function readCookie($name)
    {
        return isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : '';
    }

    /**
     * @param string $name
     * @param string $value
     * @param object|null $modx
     * @return bool
     */
    protected static function writeCookie($name, $value, $modx = null)
    {
        if (headers_sent()) {
            return false;
        }

        $secure = static::isHttps($modx);

        if (PHP_VERSION_ID >= 70300) {
            return setcookie($name, $value, array(
                'expires'  => 0,
                'path'     => '/',
                'secure'   => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ));
        }

        // PHP 7.2 does not support the options-array signature.
        return setcookie($name, $value, 0, '/; samesite=Lax', '', $secure, true);
    }

    /**
     * Direct HTTPS, forwarded proxy header (TLS termination), or MODX site_url (#165).
     *
     * @param object|null $modx
     * @return bool
     */
    protected static function isHttps($modx)
    {
        $https = isset($_SERVER['HTTPS']) && is_string($_SERVER['HTTPS'])
            ? strtolower($_SERVER['HTTPS'])
            : '';
        if ($https !== '' && $https !== 'off') {
            return true;
        }

        $forwarded = isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && is_string($_SERVER['HTTP_X_FORWARDED_PROTO'])
            ? strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]))
            : '';
        if ($forwarded === 'https') {
            return true;
        }

        if (is_object($modx) && method_exists($modx, 'getOption')) {
            $siteUrl = (string) $modx->getOption('site_url', null, '');
            return strpos($siteUrl, 'https://') === 0;
        }

        return false;
    }

    /**
     * @param string $cookie
     * @param object|null $modx
     * @return bool
     */
    protected static function isValidCookie($cookie, $modx)
    {
        $parts = static::decodeToken($cookie);
        if ($parts === null) {
            return false;
        }

        $signature = static::sign($parts[0], $modx);

        return $signature !== '' && hash_equals($signature, $parts[1]);
    }

    /**
     * @param string $nonce
     * @param string $signature
     * @return string
     */
    protected static function encodeToken($nonce, $signature)
    {
        return $nonce . '.' . $signature;
    }

    /**
     * @param string $token
     * @return array{0:string,1:string}|null
     */
    protected static function decodeToken($token)
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        return array($parts[0], $parts[1]);
    }

    /**
     * @param string $nonce
     * @param object|null $modx
     * @return string
     */
    protected static function sign($nonce, $modx)
    {
        $key = static::signingKey($modx);
        if ($key === '') {
            static::logOnce(
                'secret',
                modX::LOG_LEVEL_ERROR,
                '[Sendex] CSRF signing key is unavailable: site_id is empty; guest forms will reject submissions.',
                $modx
            );

            return '';
        }

        return hash_hmac('sha256', $nonce, $key);
    }

    /**
     * site_id is a random per-install identifier used as the HMAC key.
     *
     * On stock MODX it is a modX property loaded from config.inc.php, not a
     * system setting, so the property must win over getOption() (#238).
     *
     * @param object|null $modx
     * @return string
     */
    protected static function signingKey($modx)
    {
        if (!is_object($modx)) {
            return '';
        }

        $key = isset($modx->site_id) ? trim((string) $modx->site_id) : '';
        if ($key !== '') {
            return $key;
        }

        if (!method_exists($modx, 'getOption')) {
            return '';
        }

        return trim((string) $modx->getOption('site_id', null, ''));
    }

    /**
     * @param string $key
     * @param mixed $level
     * @param string $message
     * @param object|null $modx
     */
    protected static function logOnce($key, $level, $message, $modx)
    {
        if (!empty(static::$logged[$key])) {
            return;
        }

        if (!is_object($modx) || !method_exists($modx, 'log')) {
            return;
        }

        static::$logged[$key] = true;
        $modx->log($level, $message);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private static function parseBool($value)
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === null || $value === '') {
            return false;
        }

        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, array('1', 'true', 'yes', 'on'), true);
    }
}
