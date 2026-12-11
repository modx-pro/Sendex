<?php

/**
 * Reconcile package settings on install/upgrade (#247, #276).
 *
 * System-setting vehicles are install-only (BUILD_SETTING_UPDATE is false), so an
 * upgraded site keeps the old value forever. sendex_confirm_rate_limit changed
 * its default from 0 (rate limiting disabled) to 60; adopt the new default one
 * time only, while the setting still holds the old default and the internal
 * sendex_confirm_rate_limit_adopted marker is not set. The marker is set once
 * the default decision has materialized (fresh default, configured value, or
 * the adoption itself), so a deliberately chosen 0 afterwards survives every
 * later upgrade instead of being re-flipped to 60 each time (#276).
 */

/** @var xPDOTransport $object */
/** @var array $options */
/** @var modX $modx */

if (empty($object->xpdo)) {
    return true;
}

$modx = $object->xpdo;
$packageAction = isset($options[xPDOTransport::PACKAGE_ACTION])
    ? $options[xPDOTransport::PACKAGE_ACTION]
    : null;
if (
    $packageAction !== xPDOTransport::ACTION_INSTALL
    && $packageAction !== xPDOTransport::ACTION_UPGRADE
) {
    return true;
}

$settingClass = class_exists('MODX\\Revolution\\modSystemSetting')
    ? 'MODX\\Revolution\\modSystemSetting'
    : 'modSystemSetting';

$key = 'sendex_confirm_rate_limit';
$newDefault = '60';

/** @var modSystemSetting|null $setting */
$setting = $modx->getObject($settingClass, array('key' => $key));
if (!$setting) {
    // Fresh installs get the packaged default from the setting vehicle.
    return true;
}

$markerKey = 'sendex_confirm_rate_limit_adopted';
/** @var modSystemSetting|null $marker */
$marker = $modx->getObject($settingClass, array('key' => $markerKey));
$adopted = $marker && (string) $marker->get('value') === '1';

// Direct DB writes must refresh the cached settings in this process,
// like the migrations/policy resolvers do (#276).
$refreshSettingsCache = function () use ($modx) {
    if (method_exists($modx, 'getCacheManager')) {
        $cacheManager = $modx->getCacheManager();
        if ($cacheManager && method_exists($cacheManager, 'refresh')) {
            $cacheManager->refresh(array('system_settings' => array()));
        }
    }
};

if ((string) $setting->get('value') === '0' && !$adopted) {
    $setting->set('value', $newDefault);
    if (!$setting->save()) {
        $modx->log(
            modX::LOG_LEVEL_ERROR,
            '[Sendex] Could not update the "' . $key . '" setting to ' . $newDefault . '.'
        );

        return false;
    }

    $refreshSettingsCache();

    $modx->log(
        modX::LOG_LEVEL_INFO,
        '[Sendex] Updated "' . $key . '" from the old default 0 to ' . $newDefault . '.'
    );
}

if ($marker && !$adopted) {
    $marker->set('value', '1');
    if (!$marker->save()) {
        $modx->log(
            modX::LOG_LEVEL_ERROR,
            '[Sendex] Could not update the "' . $markerKey . '" setting.'
        );

        return false;
    }
    $refreshSettingsCache();
}

return true;
