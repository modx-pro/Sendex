<?php

/**
 * Install the Sendex access policy and keep existing managers working (#170, #244, #251).
 *
 * On install and upgrade every policy attached to manager (mgr) context access
 * is inspected:
 *
 *  - view_document / view_sendex       -> sendex_view
 *  - edit_document / new_document /
 *    edit_sendex                       -> sendex_manage, sendex_view
 *  - edit_document / send_sendex        -> sendex_send, sendex_view
 *  - edit_document                     -> sendex_export, sendex_view
 *
 * Existing capability is preserved (a content editor who could send before the
 * upgrade still can), while the new permissions can now be revoked
 * independently. Administrator always gets all four.
 *
 * The SendexPolicy is only created here when missing. Its data is never
 * rewritten on upgrade: manager changes such as a revoked sendex_send or
 * sendex_export must survive (#251). The policy template link is still repaired.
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

$templateName = 'SendexPolicyTemplate';
$policyName = 'SendexPolicy';
$permissionNames = array(
    'sendex_view',
    'sendex_manage',
    'sendex_send',
    'sendex_export',
);

/**
 * MODX 3 uses MODX\Revolution\modAccess*, MODX 2.8 the global modAccess* names.
 *
 * @param string $legacy
 * @return string
 */
$sendexClass = function ($legacy) {
    $modern = 'MODX\\Revolution\\' . $legacy;

    return class_exists($modern) ? $modern : $legacy;
};

$templateClass = $sendexClass('modAccessPolicyTemplate');
$permissionClass = $sendexClass('modAccessPermission');
$policyClass = $sendexClass('modAccessPolicy');
$templateGroupClass = $sendexClass('modAccessPolicyTemplateGroup');
$contextAccessClass = $sendexClass('modAccessContext');

/**
 * @param mixed $raw
 * @return array
 */
$decodeData = function ($raw) use ($modx) {
    if (is_array($raw)) {
        return $raw;
    }
    if (is_string($raw) && $raw !== '') {
        $decoded = $modx->fromJSON($raw);
        if (is_array($decoded)) {
            return $decoded;
        }
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return array();
};

$success = true;
$permissionsChanged = false;
$ensuredPermissions = array();

/**
 * Make one Sendex permission available on a policy template.
 *
 * Existing Manager/Editor templates get the permission too, otherwise the
 * MODX policy editor would drop the granted data key the next time the policy
 * is saved.
 *
 * @param int $templateId
 * @param string $permissionName
 * @return void
 */
$ensurePermission = function ($templateId, $permissionName) use ($modx, $permissionClass, &$ensuredPermissions, &$success) {
    $templateId = (int) $templateId;
    if ($templateId <= 0) {
        return;
    }
    $key = $templateId . ':' . $permissionName;
    if (isset($ensuredPermissions[$key])) {
        return;
    }
    $ensuredPermissions[$key] = true;

    if ($modx->getObject($permissionClass, array('template' => $templateId, 'name' => $permissionName))) {
        return;
    }

    /** @var modAccessPermission $permission */
    $permission = $modx->newObject($permissionClass);
    if (!$permission) {
        $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not create permission ' . $permissionName . '.');
        $success = false;
        return;
    }
    $permission->fromArray(array(
        'template' => $templateId,
        'name' => $permissionName,
        'description' => str_replace('sendex_', 'sendex_permission_', $permissionName),
        'value' => 1,
    ), '', true, true);
    if (!$permission->save()) {
        $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not save permission ' . $permissionName . '.');
        $success = false;
    }
};

/* -------------------------------------------------- policy template */
$template = $modx->getObject($templateClass, array('name' => $templateName));
if (!$template) {
    $group = $modx->getObject($templateGroupClass, array('name' => 'Administrator'));
    /** @var modAccessPolicyTemplate $template */
    $template = $modx->newObject($templateClass);
    if ($template) {
        $template->fromArray(array(
            'name' => $templateName,
            'description' => 'Permissions for the Sendex manager: view, manage, send and export.',
            'template_group' => $group ? (int) $group->get('id') : 1,
            'lexicon' => 'sendex:permissions',
        ), '', true, true);
        if (!$template->save()) {
            $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not save the Sendex policy template.');
            $template = null;
        }
    }
}

// The policy-template vehicle hardcodes template_group = 1. When group 1 is not
// the Administrator group, move the template once, but only while it still has
// that hardcoded default: a group an admin chose deliberately is left alone (#242).
if ($template && (int) $template->get('template_group') === 1) {
    $administratorGroup = $modx->getObject($templateGroupClass, array('name' => 'Administrator'));
    $administratorGroupId = $administratorGroup ? (int) $administratorGroup->get('id') : 0;
    if ($administratorGroupId > 1) {
        $template->set('template_group', $administratorGroupId);
        if (!$template->save()) {
            $modx->log(
                modX::LOG_LEVEL_ERROR,
                '[Sendex] Could not move the Sendex policy template to the Administrator group.'
            );
            $success = false;
        }
    }
}

$templateId = $template ? (int) $template->get('id') : 0;
if ($templateId <= 0) {
    $modx->log(
        modX::LOG_LEVEL_ERROR,
        '[Sendex] Could not create the Sendex policy template; existing manager policies are kept.'
    );
    $success = false;
}

/* -------------------------------------------------- permissions + policy */
/** @var modAccessPolicy|null $policy */
$policy = null;

if ($templateId > 0) {
    foreach ($permissionNames as $permissionName) {
        $ensurePermission($templateId, $permissionName);
    }

    $defaultData = array();
    foreach ($permissionNames as $permissionName) {
        $defaultData[$permissionName] = true;
    }

    $policy = $modx->getObject($policyClass, array('name' => $policyName));
    if (!$policy) {
        /** @var modAccessPolicy $policy */
        $policy = $modx->newObject($policyClass);
        if ($policy) {
            $policy->fromArray(array(
                'name' => $policyName,
                'description' => 'Full access to Sendex newsletters, subscribers, queue and sending.',
                'template' => $templateId,
                'lexicon' => 'sendex:permissions',
                'data' => $defaultData,
            ), '', true, true);
            if (!$policy->save()) {
                $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not save the Sendex access policy.');
                $policy = null;
            }
        }
        if (!$policy) {
            $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not create the Sendex access policy.');
            $success = false;
        }
    } else {
        // Never merge default permissions into an existing policy: that would
        // silently re-grant what a manager revoked (#251). Only repair the
        // template link, which the transport used to reset on every upgrade.
        if ((int) $policy->get('template') !== $templateId) {
            $policy->set('template', $templateId);
            if (!$policy->save()) {
                $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Could not update the Sendex access policy.');
                $success = false;
            }
        }
    }
}

/* -------------------------------------------------- existing policies */
$policyIds = array();

/** @var modAccessContext[] $accesses */
$accesses = $modx->getCollection($contextAccessClass, array('target' => 'mgr'));
if (!is_array($accesses) && !($accesses instanceof Traversable)) {
    $accesses = array();
}
foreach ($accesses as $access) {
    $policyId = (int) $access->get('policy');
    if ($policyId > 0) {
        $policyIds[$policyId] = $policyId;
    }
}

$administratorPolicy = $modx->getObject($policyClass, array('name' => 'Administrator'));
if ($administratorPolicy) {
    $policyIds[(int) $administratorPolicy->get('id')] = (int) $administratorPolicy->get('id');
}

$sendexPolicyId = $policy ? (int) $policy->get('id') : 0;

foreach ($policyIds as $policyId) {
    if ($policyId <= 0 || $policyId === $sendexPolicyId) {
        continue;
    }

    /** @var modAccessPolicy $targetPolicy */
    $targetPolicy = $modx->getObject($policyClass, $policyId);
    if (!$targetPolicy) {
        continue;
    }

    $data = $decodeData($targetPolicy->get('data'));
    $isAdministrator = $targetPolicy->get('name') === 'Administrator';

    // Install behaves like upgrade here: a manager who could open the Sendex
    // manager through edit_document/view_document before the package was
    // installed keeps that capability. Otherwise the new sendex_view menu
    // permission would hide Sendex from every group except Administrator (#244).
    $canView = $isAdministrator
        || !empty($data['view_document'])
        || !empty($data['view_sendex']);
    $canManage = $isAdministrator
        || !empty($data['edit_document'])
        || !empty($data['new_document'])
        || !empty($data['edit_sendex']);
    $canSend = $isAdministrator
        || !empty($data['edit_document'])
        || !empty($data['send_sendex']);
    $canExport = $isAdministrator
        || !empty($data['edit_document']);

    $granted = array();
    if ($canView || $canManage || $canSend || $canExport) {
        $granted[] = 'sendex_view';
    }
    if ($canManage) {
        $granted[] = 'sendex_manage';
    }
    if ($canSend) {
        $granted[] = 'sendex_send';
    }
    if ($canExport) {
        $granted[] = 'sendex_export';
    }
    if (empty($granted)) {
        continue;
    }

    $targetTemplateId = (int) $targetPolicy->get('template');
    foreach ($granted as $permissionName) {
        $ensurePermission($targetTemplateId, $permissionName);
    }

    $changed = false;
    foreach ($granted as $permissionName) {
        if (!array_key_exists($permissionName, $data)) {
            $data[$permissionName] = true;
            $changed = true;
        }
    }
    if (!$changed) {
        continue;
    }

    $targetPolicy->set('data', $data);
    if (!$targetPolicy->save()) {
        $modx->log(
            modX::LOG_LEVEL_ERROR,
            '[Sendex] Could not grant Sendex permissions to access policy "'
            . $targetPolicy->get('name') . '".'
        );
        $success = false;
    } else {
        $permissionsChanged = true;
        $modx->log(
            modX::LOG_LEVEL_INFO,
            '[Sendex] Granted Sendex permissions to access policy "'
            . $targetPolicy->get('name') . '".'
        );
    }
}

if ($permissionsChanged && method_exists($modx, 'getCacheManager')) {
    $cacheManager = $modx->getCacheManager();
    if ($cacheManager && method_exists($cacheManager, 'flushPermissions')) {
        $cacheManager->flushPermissions();
    }
}

return $success;
