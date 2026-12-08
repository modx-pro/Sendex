<?php

/**
 * Assert the 1.1.3 -> current upgrade results (#175).
 *
 * Expected outcome, see tests/Integration/fixtures/legacy-1.1.3.php:
 *  - the guest duplicate of the admin email is collapsed, the row with user_id > 0 is kept,
 *  - queue rows are remapped to the kept subscriber and the orphan newsletter row is purged,
 *  - subscriber emails are lowercased,
 *  - the two stock form chunks are replaced with the packaged CSRF versions, while the
 *    customized unsubscribe chunk and the legacy activate chunk stay untouched,
 *  - the #166 warning about the customized chunk is logged,
 *  - settings and plugin events of the current package are in place.
 */

require_once __DIR__ . '/lib.php';

$admin = it_admin_user();

/* ------------------------------------------------------------------ subscribers */

$subscribers = it_all(
    'SELECT id, newsletter_id, user_id, email FROM ' . it_table('sendex_subscribers')
    . ' ORDER BY id'
);
$ids = array();
foreach ($subscribers as $row) {
    $ids[] = (int) $row['id'];
}
it_equals(array(1, 3, 4), $ids, 'duplicate subscriber collapsed, other rows kept');

$kept = it_one(
    'SELECT id, user_id, email FROM ' . it_table('sendex_subscribers') . ' WHERE id = 1'
);
if (it_check($kept !== null, 'kept subscriber row exists')) {
    it_equals((int) $admin['id'], (int) $kept['user_id'], 'collapse kept the row with user_id > 0');
    it_equals(
        strtolower((string) $admin['email']),
        strtolower((string) $kept['email']),
        'kept subscriber email'
    );
}

$guest = it_one(
    'SELECT id, user_id FROM ' . it_table('sendex_subscribers') . ' WHERE id = 3'
);
if (it_check($guest !== null, 'guest subscriber row survived')) {
    it_equals(0, (int) $guest['user_id'], 'guest subscriber keeps user_id 0');
}

$other = it_one(
    'SELECT id, email FROM ' . it_table('sendex_subscribers') . ' WHERE id = 4'
);
if (it_check($other !== null, 'second newsletter subscriber survived')) {
    it_equals('other@example.com', (string) $other['email'], 'subscriber email was lowercased');
}

/* ------------------------------------------------------------------ queue */

$queue = it_all(
    'SELECT id, subscriber_id FROM ' . it_table('sendex_queue') . ' ORDER BY id'
);
$queueIds = array();
$queueSubscribers = array();
foreach ($queue as $row) {
    $queueIds[] = (int) $row['id'];
    $queueSubscribers[] = (int) $row['subscriber_id'];
}
it_equals(array(1, 2, 3), $queueIds, 'orphan queue row was purged');
it_equals(array(1, 1, 3), $queueSubscribers, 'queue subscriber_id remapped to the kept rows');

/* ------------------------------------------------------------------ chunks */

$componentPath = it_modx_dir() . '/core/components/sendex/';
$upgraded = array(
    'tpl.Sendex.subscribe.auth' => 'subscribe.auth',
    'tpl.Sendex.subscribe.guest' => 'subscribe.guest',
);
foreach ($upgraded as $name => $file) {
    $content = it_scalar(
        'SELECT snippet FROM ' . it_core_table('modChunk') . ' WHERE name = ?',
        array($name)
    );
    $packaged = (string) file_get_contents($componentPath . 'elements/chunks/chunk.' . $file . '.tpl');
    it_equals($packaged, (string) $content, 'stock chunk ' . $name . ' was upgraded');
    it_contains('sendex_csrf', (string) $content, 'upgraded chunk ' . $name . ' has the CSRF field');
}

$custom = it_scalar(
    'SELECT snippet FROM ' . it_core_table('modChunk') . ' WHERE name = ?',
    array('tpl.Sendex.unsubscribe')
);
it_contains('legacy custom unsubscribe chunk', (string) $custom, 'customized chunk was left untouched');

$activate = it_scalar(
    'SELECT snippet FROM ' . it_core_table('modChunk') . ' WHERE name = ?',
    array('tpl.Sendex.activate')
);
it_contains('legacy activate chunk', (string) $activate, 'legacy activate chunk was left untouched');

if (!it_log_contains('was customized and lacks sendex_csrf')) {
    it_warn('customized chunk warning was not found in MODX/PHP logs (build logs are echoed)');
} else {
    it_check(true, 'upgrade logged the customized chunk warning (#166)');
}

/* ------------------------------------------------------------------ manager menu */

$modxMajor = it_modx_major(it_modx());
$menus = it_all(
    'SELECT parent, menuindex, permissions, action'
    . ($modxMajor >= 3 ? ', namespace' : '')
    . ' FROM ' . it_core_table('modMenu') . ' WHERE text = ?',
    array('sendex')
);
it_equals(1, count($menus), 'exactly one sendex manager menu row after upgrade');
if ($menus) {
    $menu = $menus[0];
    it_equals('tools', (string) $menu['parent'], 'upgrade kept the user menu parent');
    it_equals(7, (int) $menu['menuindex'], 'upgrade kept the user menu ordering');
    it_equals('view_document', (string) $menu['permissions'], 'menu permission was reconciled');
    if ($modxMajor >= 3) {
        it_equals('index', (string) $menu['action'], 'MODX 3 menu action was reconciled');
        it_equals('sendex', (string) $menu['namespace'], 'MODX 3 menu namespace was reconciled');
    } else {
        $menuAction = it_one(
            'SELECT namespace, controller FROM ' . it_core_table('modAction') . ' WHERE id = ?',
            array((int) $menu['action'])
        );
        if (it_check($menuAction !== null, 'menu points to an existing MODX 2 action')) {
            it_equals('sendex', (string) $menuAction['namespace'], 'MODX 2 action namespace was reconciled');
            it_equals('index', (string) $menuAction['controller'], 'MODX 2 action controller was reconciled');
        }
    }
}

/* ------------------------------------------------------------------ package elements */

$pluginId = (int) it_scalar(
    'SELECT id FROM ' . it_core_table('modPlugin') . ' WHERE name = ?',
    array('Sendex')
);
it_check($pluginId > 0, 'Sendex plugin exists after the upgrade');

if ($pluginId > 0) {
    $events = it_all(
        'SELECT event FROM ' . it_core_table('modPluginEvent') . ' WHERE pluginid = ?',
        array($pluginId)
    );
    $names = array();
    foreach ($events as $row) {
        $names[] = (string) $row['event'];
    }
    foreach (array('OnManagerPageInit', 'OnUserActivate', 'OnUserSave') as $event) {
        it_check(in_array($event, $names, true), 'plugin event ' . $event . ' is registered');
    }
}

$settings = array(
    'sendex_csrf_protect',
    'sendex_confirm_email',
    'sendex_export_fields',
    'sendex_confirm_rate_limit',
    'sendex_hide_export_button',
    'sendex_queue_max_attempts',
    'sendex_queue_limit',
    'sendex_unsubscribe_page',
);
foreach ($settings as $key) {
    $value = it_scalar(
        'SELECT value FROM ' . it_core_table('modSystemSetting') . ' WHERE `key` = ?',
        array($key)
    );
    it_check($value !== null, 'setting ' . $key . ' exists after the upgrade');
}

exit(it_summary('assert-upgrade-legacy'));
