<?php

/**
 * Reconcile the Sendex manager menu on install/upgrade (#178).
 *
 * The menu vehicle is install-only (BUILD_MENU_UPDATE is false), so an existing menu row
 * keeps its old action/permissions forever. This resolver updates the package-owned fields
 * for the MODX version in use:
 *
 *  - MODX 2.8: modMenu.action -> modAction(namespace=sendex, controller=index)
 *  - MODX 3.x: modMenu.action = 'index', modMenu.namespace = 'sendex'
 *  - both:     modMenu.permissions = 'sendex_view'
 *
 * User-managed fields (parent, menuindex, icon, description, params, handler) are left
 * untouched, and a missing menu row is created exactly once.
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

$menuText = 'sendex';
$expectedAction = 'index';
$expectedNamespace = 'sendex';
$expectedPermission = 'sendex_view';

$version = $modx->getVersionData();
$majorVersion = is_array($version) && isset($version['version']) ? (int) $version['version'] : 0;
if ($majorVersion === 0) {
    $majorVersion = class_exists('modAction') ? 2 : 3;
}
$usesModAction = $majorVersion < 3;

$success = true;

/* ------------------------------------------------------------------ menu row */

$menu = $modx->getObject('modMenu', array('text' => $menuText));
$created = false;
if (!$menu) {
    $menu = $modx->newObject('modMenu');
    if (!$menu) {
        $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not create the manager menu.');
        return false;
    }
    $created = true;
    $menu->set('text', $menuText);
    $menu->set('parent', 'components');
    $menu->set('description', 'sendex_menu_desc');
    $menu->set('icon', $usesModAction ? 'images/icons/plugin.gif' : 'icon icon-envelope-o');
    $menu->set('menuindex', 0);
    $menu->set('params', '');
    $menu->set('handler', '');
}

/* ------------------------------------------------------------------ action */

if ($usesModAction) {
    $action = $modx->getObject('modAction', array(
        'namespace' => $expectedNamespace,
        'controller' => $expectedAction,
    ));
    if (!$action) {
        $currentActionId = $menu->get('action');
        if (is_object($currentActionId)) {
            $currentActionId = $currentActionId->get('id');
        }
        $currentActionId = (int) $currentActionId;
        if ($currentActionId > 0) {
            $currentAction = $modx->getObject('modAction', $currentActionId);
            // Never rewrite an action owned by another namespace, or one another
            // menu entry still references: that would break the other entry
            // (#252, #279). Legacy same-namespace actions referenced only by
            // this menu keep the intended migration to sendex/index.
            $sharedWithAnotherMenu = (int) $modx->getCount('modMenu', array('action' => $currentActionId)) > 1;
            if (
                $currentAction
                && (string) $currentAction->get('namespace') === $expectedNamespace
                && !$sharedWithAnotherMenu
            ) {
                $action = $currentAction;
            }
        }
        if (!$action) {
            $action = $modx->newObject('modAction');
        }
    }
    if (!$action) {
        $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not create the manager menu action.');
        return false;
    }

    $action->set('namespace', $expectedNamespace);
    $action->set('controller', $expectedAction);
    $action->set('parent', 0);
    $action->set('haslayout', 1);
    $action->set('lang_topics', $expectedNamespace . ':default');
    $action->set('assets', '');
    if (!$action->save()) {
        $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not save the manager menu action.');
        $success = false;
    } else {
        $menu->set('action', (int) $action->get('id'));
    }
} else {
    $menu->set('action', $expectedAction);
    $menu->set('namespace', $expectedNamespace);
}

$menu->set('permissions', $expectedPermission);

if (!$menu->save()) {
    $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not save the manager menu.');
    $success = false;
} elseif ($created) {
    $modx->log(modX::LOG_LEVEL_INFO, '[Sendex] Created manager menu "' . $menuText . '".');
} else {
    $modx->log(modX::LOG_LEVEL_INFO, '[Sendex] Reconciled manager menu "' . $menuText . '".');
}

return $success;
