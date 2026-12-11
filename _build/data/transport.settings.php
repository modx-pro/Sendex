<?php

$settings = [];

$tmp = [
    'export_fields'      => [
        'xtype' => 'textfield',
        'value' => 'email',
        'key'   => 'sendex_export_fields',
        'area'  => 'sendex_main',
    ],
    'hide_export_button' => array(
        'xtype' => 'combo-boolean',
        'value' => false,
        'key'   => 'sendex_hide_export_button',
        'area'  => 'sendex_main',
    ),
    'confirm_email'      => array(
        'xtype' => 'combo-boolean',
        'value' => true,
        'key'   => 'sendex_confirm_email',
        'area'  => 'sendex_main',
    ),
    'confirm_rate_limit' => array(
        'xtype' => 'textfield',
        'value' => 60,
        'key'   => 'sendex_confirm_rate_limit',
        'area'  => 'sendex_main',
    ),
    'confirm_rate_limit_adopted' => array(
        'xtype' => 'combo-boolean',
        'value' => false,
        'key'   => 'sendex_confirm_rate_limit_adopted',
        'area'  => 'sendex_main',
    ),
    'csrf_protect'       => array(
        'xtype' => 'combo-boolean',
        'value' => true,
        'key'   => 'sendex_csrf_protect',
        'area'  => 'sendex_main',
    ),
    'unsubscribe_require_confirm' => array(
        'xtype' => 'combo-boolean',
        'value' => true,
        'key'   => 'sendex_unsubscribe_require_confirm',
        'area'  => 'sendex_main',
    ),
    'queue_max_attempts' => array(
        'xtype' => 'numberfield',
        'value' => 5,
        'key'   => 'sendex_queue_max_attempts',
        'area'  => 'sendex_main',
    ),
    'queue_limit'        => array(
        'xtype' => 'numberfield',
        'value' => 100,
        'key'   => 'sendex_queue_limit',
        'area'  => 'sendex_main',
    ),
    'unsubscribe_page'   => array(
        'xtype' => 'numberfield',
        'value' => 0,
        'key'   => 'sendex_unsubscribe_page',
        'area'  => 'sendex_main',
    ),
];

foreach ($tmp as $k => $v) {
    /* @var modSystemSetting $setting */
    $setting = $modx->newObject('modSystemSetting');
    $setting->fromArray(array_merge(
        array(
            'key'       => 'sendex_' . $k,
            'namespace' => PKG_NAME_LOWER,
        ),
        $v
    ), '', true, true);

    $settings[] = $setting;
}

unset($tmp);
return $settings;
