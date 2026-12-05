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

    public static function reset()
    {
        static::$sessionActive = false;
        static::$cookies = array();
        static::$writtenCookies = array();
        static::$writeCookies = true;
        static::$logged = array();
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
        static::$cookies[$name] = $value;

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
