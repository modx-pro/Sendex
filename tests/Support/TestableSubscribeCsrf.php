<?php

require_once dirname(__DIR__, 2) . '/core/components/sendex/model/sendex/sxsubscribecsrf.class.php';

/**
 * In-memory session/cookie seams for sxSubscribeCsrf tests (#165).
 */
class TestableSubscribeCsrf extends sxSubscribeCsrf
{
    /** @var bool */
    public static $sessionActive = false;

    /** @var array<string,string> */
    public static $cookies = array();

    /** @var array<string,string> */
    public static $writtenCookies = array();

    /** @var bool */
    public static $writeCookies = true;

    /**
     * Seam switch: when true (default, legacy tests), writeCookie() also
     * populates the read-side cookie map. Set false to mimic real
     * setcookie() semantics, which never updates $_COOKIE within the
     * request — the faithful multi-widget scenario of #270.
     *
     * @var bool
     */
    public static $populateCookiesOnWrite = true;

    public static function reset()
    {
        static::$sessionActive = false;
        static::$cookies = array();
        static::$writtenCookies = array();
        static::$writeCookies = true;
        static::$populateCookiesOnWrite = true;
        static::$logged = array();
        static::$cookieToken = null;
        $_SESSION = array();
    }

    /**
     * @return bool
     */
    protected static function sessionActive()
    {
        return static::$sessionActive;
    }

    /**
     * @param string $name
     * @return string
     */
    protected static function readCookie($name)
    {
        return isset(static::$cookies[$name]) ? (string) static::$cookies[$name] : '';
    }

    /**
     * @param string $name
     * @param string $value
     * @param object|null $modx
     * @return bool
     */
    protected static function writeCookie($name, $value, $modx = null)
    {
        if (!static::$writeCookies) {
            return false;
        }

        static::$writtenCookies[$name] = $value;
        if (static::$populateCookiesOnWrite) {
            static::$cookies[$name] = $value;
        }

        return true;
    }

    /**
     * @param object|null $modx
     * @return bool
     */
    public static function isHttpsRequest($modx)
    {
        return static::isHttps($modx);
    }
}
