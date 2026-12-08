<?php

/**
 * Per-flush object memoization (#179).
 *
 * Enabled for the duration of one queue flush and reset afterwards, so a
 * long-running process does not serve stale newsletters or templates.
 */
class sxObjectCache
{
    /** @var array<string,object|null> */
    protected static $cache = array();

    /** @var bool */
    protected static $enabled = false;

    /** Start memoization. */
    public static function enable()
    {
        self::$cache = array();
        self::$enabled = true;
    }

    /** Drop memoization. */
    public static function reset()
    {
        self::$cache = array();
        self::$enabled = false;
    }

    /**
     * @param object $xpdo
     * @param string $class
     * @param int $id
     * @return object|null
     */
    public static function get($xpdo, $class, $id)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        if (!self::$enabled) {
            return $xpdo->getObject($class, $id);
        }

        $key = $class . ':' . $id;
        if (!array_key_exists($key, self::$cache)) {
            self::$cache[$key] = $xpdo->getObject($class, $id);
        }

        return self::$cache[$key];
    }
}
