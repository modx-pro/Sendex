<?php

/**
 * Sendex access policy (#170).
 *
 * The policy is linked to SendexPolicyTemplate by the policy resolver, because
 * the template id is not known while the transport is built.
 */

$policies = array();

$tmp = array(
    'SendexPolicy' => array(
        'description' => 'Full access to Sendex newsletters, subscribers, queue and sending.',
        'data' => array(
            'sendex_view' => true,
            'sendex_manage' => true,
            'sendex_send' => true,
            'sendex_export' => true,
        ),
    ),
);

/** @var modX $modx */
foreach ($tmp as $name => $fields) {
    /** @var modAccessPolicy $policy */
    $policy = $modx->newObject(sendexAccessClass('modAccessPolicy'));
    $policy->fromArray(array_merge(array(
        'name' => $name,
        'lexicon' => PKG_NAME_LOWER . ':permissions',
    ), $fields), '', true, true);

    $policies[] = $policy;
}

unset($tmp, $name, $fields, $policy);

return $policies;
