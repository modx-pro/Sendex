<?php

$properties = array();

$tmp = array(
    'id'                => array(
        'type'  => 'numberfield',
        'value' => '',
    ),
    'showInactive'      => array(
        'type'  => 'combo-boolean',
        'value' => false,
    ),
    'msgClass'          => array(
        'type'  => 'textfield',
        'value' => 'active',
    ),
    'tplSubscribeAuth'  => array(
        'type'  => 'textfield',
        'value' => 'tpl.Sendex.subscribe.auth',
    ),
    'tplSubscribeGuest' => array(
        'type'  => 'textfield',
        'value' => 'tpl.Sendex.subscribe.guest',
    ),
    'tplUnsubscribe'    => array(
        'type'  => 'textfield',
        'value' => 'tpl.Sendex.unsubscribe',
    ),
    'tplConfirm'        => array(
        'type'  => 'textfield',
        'value' => 'tpl.Sendex.confirm',
    ),
    'tplActivate'       => array(
        'type'  => 'textfield',
        'value' => 'tpl.Sendex.activate',
    ),
    'confirmEmail'      => array(
        'type'  => 'combo-boolean',
        'value' => '',
    ),
    'confirmRateLimit'  => array(
        'type'  => 'numberfield',
        'value' => '',
    ),
    'csrfProtect'       => array(
        'type'  => 'combo-boolean',
        'value' => '',
    ),
    'sendex_unsubscribe_require_confirm' => array(
        'type'  => 'combo-boolean',
        'value' => '',
    ),
    'loadJs'            => array(
        'type'  => 'combo-boolean',
        'value' => true,
    ),
    'widgetKey'         => array(
        'type'  => 'textfield',
        'value' => '',
    ),
    'linkTTL'           => array(
        'type'  => 'numberfield',
        'value' => 1800,
    ),
);

foreach ($tmp as $k => $v) {
    $properties[] = array_merge(
        array(
            'name'    => $k,
            'desc'    => PKG_NAME_LOWER . '_prop_' . $k,
            'lexicon' => PKG_NAME_LOWER . ':properties',
        ),
        $v
    );
}

return $properties;
