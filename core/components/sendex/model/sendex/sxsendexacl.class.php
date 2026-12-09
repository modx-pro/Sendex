<?php

/**
 * Sendex manager ACL: dedicated permissions with a legacy fallback (#170).
 *
 * The fallback is only active while the current user's policy does not carry
 * any Sendex permission (for example when files were updated without running
 * the package upgrade, or when their group uses a policy created before the
 * Sendex permissions existed, #244). Once the user has one Sendex permission,
 * the dedicated permissions are the only gate and a content editor can no
 * longer send or export by holding edit_document.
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
     * Whether the current user's access policy carries a Sendex permission.
     *
     * This is deliberately a per-user check. Testing whether any
     * sendex_manage permission row exists would disable the legacy fallback
     * for a manager whose own policy has no Sendex permission, hiding the menu
     * and denying every processor with no warning (#244).
     *
     * @param modX $modx
     * @return bool
     */
    public static function isInstalled($modx)
    {
        if (!is_object($modx) || !method_exists($modx, 'hasPermission')) {
            return false;
        }

        foreach (self::all() as $permission) {
            if ($modx->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }
}
