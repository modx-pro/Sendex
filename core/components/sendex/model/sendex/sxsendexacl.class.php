<?php

/**
 * Sendex manager ACL: dedicated permissions with a legacy fallback (#170).
 *
 * The fallback is only active while the Sendex policy permissions are not
 * installed (for example when files were updated without running the package
 * upgrade). Once the policy is installed, the dedicated permissions are the
 * only gate and a content editor can no longer send or export by holding
 * edit_document.
 */
class sxSendexAcl
{
    const VIEW = 'sendex_view';
    const MANAGE = 'sendex_manage';
    const SEND = 'sendex_send';
    const EXPORT = 'sendex_export';

    /**
     * @return string[]
     */
    public static function all()
    {
        return array(self::VIEW, self::MANAGE, self::SEND, self::EXPORT);
    }

    /**
     * Check a dedicated permission, falling back to old permissions only when
     * the Sendex policy is not installed yet.
     *
     * @param modX $modx
     * @param string $permission
     * @param string[] $legacy
     * @return bool
     */
    public static function allows($modx, $permission, array $legacy = array())
    {
        if ($modx->hasPermission($permission)) {
            return true;
        }
        if (self::isInstalled($modx)) {
            return false;
        }

        foreach ($legacy as $legacyPermission) {
            if ($legacyPermission !== '' && $modx->hasPermission($legacyPermission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the Sendex policy permissions are installed in this MODX.
     *
     * @param modX $modx
     * @return bool
     */
    public static function isInstalled($modx)
    {
        if (!is_object($modx) || !method_exists($modx, 'getObject')) {
            return false;
        }

        $class = class_exists('MODX\\Revolution\\modAccessPermission')
            ? 'MODX\\Revolution\\modAccessPermission'
            : 'modAccessPermission';

        return (bool) $modx->getObject($class, array('name' => self::MANAGE));
    }
}
