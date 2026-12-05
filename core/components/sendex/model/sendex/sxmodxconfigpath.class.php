<?php

/**
 * Resolve path to MODX config.core.php when core may be outside the web root (#168).
 */
class sxModxConfigPath
{
    /**
     * First existing file among env → explicit → default.
     *
     * @param string|null $explicitPath CLI/arg path
     * @param string|null $defaultPath Traditional layout fallback
     * @param string|null $envValue e.g. MODX_CONFIG_CORE
     * @return string|null Absolute or relative path that exists, or null
     */
    public static function resolveConfigCoreFile($explicitPath, $defaultPath, $envValue)
    {
        $candidates = array($envValue, $explicitPath, $defaultPath);
        foreach ($candidates as $path) {
            if (!is_string($path)) {
                continue;
            }
            $path = trim($path);
            if ($path === '') {
                continue;
            }
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return bool
     */
    public static function corePathDefined()
    {
        return defined('MODX_CORE_PATH') && (string) MODX_CORE_PATH !== '';
    }
}
