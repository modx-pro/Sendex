<?php

// The same class may be loaded from the source tree and the installed package
// in one process (build + auto-install resolver, #177).
if (!class_exists('sxModxConfigPath', false)) {
    require_once __DIR__ . '/sxmodxconfigpath.class.php';
}

/**
 * Single MODX boot for CLI tools, migrations, cron and build scripts (#177).
 *
 * Reuses an already booted instance (resolver, build script) and otherwise
 * loads MODX 3 through vendor/autoload.php or falls back to the MODX 2 core.
 */
class sxModxBoot
{
    /** @var object|null */
    protected static $modx = null;

    /**
     * Boot MODX once per process or return an existing instance untouched.
     *
     * @param object|null $modx Existing MODX instance
     * @param array $options config_core (explicit path), default_config_core, context
     * @return object
     * @throws RuntimeException
     */
    public static function boot($modx = null, array $options = array())
    {
        if (is_object($modx)) {
            self::$modx = $modx;

            return $modx;
        }

        if (is_object(self::$modx)) {
            return self::$modx;
        }

        if (!sxModxConfigPath::corePathDefined()) {
            $env = getenv('MODX_CONFIG_CORE');
            $configCore = sxModxConfigPath::resolveConfigCoreFile(
                isset($options['config_core']) ? $options['config_core'] : null,
                isset($options['default_config_core']) ? $options['default_config_core'] : null,
                ($env !== false && $env !== '') ? $env : null
            );
            if ($configCore === null) {
                throw new RuntimeException(
                    'MODX config.core.php not found.'
                    . ' Set MODX_CONFIG_CORE or pass the path to config.core.php.'
                );
            }
            require_once $configCore;
        }

        if (!sxModxConfigPath::corePathDefined()) {
            throw new RuntimeException('MODX_CORE_PATH not defined in config.core.php');
        }

        $class = self::loadModxClass();

        // MODX 2 defines this while loading modx.class.php; MODX 3 autoload does not.
        if (PHP_SAPI === 'cli' && !defined('XPDO_CLI_MODE')) {
            define('XPDO_CLI_MODE', true);
        }

        /** @var object $modx */
        $modx = new $class();
        $modx->initialize(isset($options['context']) ? $options['context'] : 'mgr');

        self::$modx = $modx;

        return $modx;
    }

    /**
     * Remembered MODX instance, if any.
     *
     * @return object|null
     */
    public static function get()
    {
        return self::$modx;
    }

    /**
     * Forget the remembered instance (tests, long-running workers).
     *
     * @return void
     */
    public static function reset()
    {
        self::$modx = null;
    }

    /**
     * Resolve the MODX entry class: MODX 3 autoload first, MODX 2 core second.
     *
     * @return string Class name
     * @throws RuntimeException
     */
    public static function loadModxClass()
    {
        if (!sxModxConfigPath::corePathDefined()) {
            throw new RuntimeException('MODX_CORE_PATH not defined');
        }

        $corePath = rtrim((string) MODX_CORE_PATH, '/\\') . '/';

        $autoload = $corePath . 'vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }

        $modernClass = 'MODX\\Revolution\\modX';
        if (class_exists($modernClass)) {
            return $modernClass;
        }

        if (!class_exists('modX', false)) {
            $legacy = $corePath . 'model/modx/modx.class.php';
            if (is_file($legacy)) {
                require_once $legacy;
            }
        }

        if (class_exists('modX', false)) {
            return 'modX';
        }

        throw new RuntimeException('MODX class not found in ' . $corePath);
    }
}
