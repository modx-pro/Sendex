<?php

/**
 * Sendex access policy template and its dedicated permissions (#170).
 */

$templates = array();

$tmp = array(
    'SendexPolicyTemplate' => array(
        'description' => 'Permissions for the Sendex manager: view, manage, send and export.',
        // Core "Administrator" policy template group.
        'template_group' => 1,
        'permissions' => array(
            'sendex_view' => array(
                'description' => 'sendex_permission_view',
            ),
            'sendex_manage' => array(
                'description' => 'sendex_permission_manage',
            ),
            'sendex_send' => array(
                'description' => 'sendex_permission_send',
            ),
            'sendex_export' => array(
                'description' => 'sendex_permission_export',
            ),
        ),
    ),
);

/** @var modX $modx */
foreach ($tmp as $name => $fields) {
    $permissions = array();

    if (isset($fields['permissions']) && is_array($fields['permissions'])) {
        foreach ($fields['permissions'] as $permissionName => $permissionFields) {
            /** @var modAccessPermission $permission */
            $permission = $modx->newObject(sendexAccessClass('modAccessPermission'));
            $permission->fromArray(array_merge(array(
                'name' => $permissionName,
                'description' => $permissionName,
                'value' => true,
            ), $permissionFields), '', true, true);
            $permissions[] = $permission;
        }
    }
    unset($fields['permissions']);

    /** @var modAccessPolicyTemplate $template */
    $template = $modx->newObject(sendexAccessClass('modAccessPolicyTemplate'));
    $template->fromArray(array_merge(array(
        'name' => $name,
        'lexicon' => PKG_NAME_LOWER . ':permissions',
    ), $fields), '', true, true);

    if (!empty($permissions)) {
        $template->addMany($permissions);
    }

    $templates[] = $template;
}

unset($tmp, $name, $fields, $permissions, $permissionName, $permissionFields, $permission, $template);

return $templates;
