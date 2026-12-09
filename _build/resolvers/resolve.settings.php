<?php

/**
 * Reconcile package settings on install/upgrade (#247).
 *
 * System-setting vehicles are install-only (BUILD_SETTING_UPDATE is false), so an
 * upgraded site keeps the old value forever. sendex_confirm_rate_limit changed
 * its default from 0 (rate limiting disabled) to 60; adopt the new default only
 * while the setting still holds the old default, so a configured window is kept.
 * A deliberately chosen 0 cannot be told apart from the old default and becomes
 * 60 once; set it back to 0 to disable rate limiting after the upgrade.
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

if ((string) $setting->get('value') !== '0') {
    return true;
}

$setting->set('value', $newDefault);
if (!$setting->save()) {
    $modx->log(
        modX::LOG_LEVEL_ERROR,
        '[Sendex] Could not update the "' . $key . '" setting to ' . $newDefault . '.'
    );

    return false;
}

$modx->log(
    modX::LOG_LEVEL_INFO,
    '[Sendex] Updated "' . $key . '" from the old default 0 to ' . $newDefault . '.'
);

return true;
