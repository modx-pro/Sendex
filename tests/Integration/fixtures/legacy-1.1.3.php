<?php

/**
 * Recreate a Sendex 1.1.3 install on top of a fresh MODX (#175).
 *
 * The fixture is the state an upgrade has to survive:
 *  - MyISAM / utf8 tables from the 1.1.3 schema (no claim columns, CHAR(40) codes,
 *    unique key on (newsletter_id, user_id, email)),
 *  - a guest + user pair with the same email (duplicate for the 2.x unique key),
 *  - queue rows pointing at the duplicate, at a correct subscriber, at 0 with only an
 *    email (backfill) and at a deleted newsletter (orphan purge),
 *  - the two stock form chunks in their pre-CSRF 1.1.4 variant plus customized chunks,
 *  - a modTransportPackage row so the next install runs as an upgrade.
 *
 * Legacy chunk bodies are read from sxStockChunkUpgrade so the fixture cannot drift from
 * the variants #166 recognises.
 */

require_once __DIR__ . '/../lib.php';

$modx = it_modx();
$pdo = it_pdo();
$prefix = it_prefix();

// Capture upgrade warnings (e.g. customized stock chunks) in the MODX log.
$logLevel = $modx->getObject('modSystemSetting', array('key' => 'log_level'));
if (!is_object($logLevel)) {
    $logLevel = $modx->newObject('modSystemSetting');
    $logLevel->set('key', 'log_level');
    $logLevel->set('namespace', 'core');
    $logLevel->set('xtype', 'textfield');
    $logLevel->set('area', 'system');
}
$logLevel->set('value', '4');
$logLevel->save();
it_clear_cache();

$admin = it_admin_user();
$adminId = (int) $admin['id'];
$adminEmail = strtolower((string) $admin['email']);

$templateId = (int) it_scalar(
    'SELECT id FROM ' . it_core_table('modTemplate') . ' ORDER BY id LIMIT 1'
);

/* ------------------------------------------------------------------ legacy tables */

$ddl = array(
    "CREATE TABLE `{$prefix}sendex_newsletters` (
        `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `name` VARCHAR(100) NOT NULL DEFAULT '',
        `description` TEXT NULL,
        `active` TINYINT(1) UNSIGNED NULL DEFAULT 1,
        `template` INT(10) UNSIGNED NULL DEFAULT 0,
        `image` VARCHAR(255) NULL DEFAULT '',
        `email_subject` VARCHAR(255) NULL DEFAULT '',
        `email_from` VARCHAR(255) NULL DEFAULT '',
        `email_from_name` VARCHAR(255) NULL DEFAULT '',
        `email_reply` VARCHAR(255) NULL DEFAULT '',
        PRIMARY KEY (`id`),
        KEY `name` (`name`),
        KEY `active` (`active`)
    ) ENGINE=MyISAM DEFAULT CHARSET=utf8",
    "CREATE TABLE `{$prefix}sendex_subscribers` (
        `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `newsletter_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
        `user_id` INT(10) UNSIGNED NULL DEFAULT 0,
        `email` VARCHAR(255) NULL DEFAULT '',
        `code` CHAR(40) NULL DEFAULT '',
        PRIMARY KEY (`id`),
        UNIQUE KEY `key` (`newsletter_id`, `user_id`, `email`),
        UNIQUE KEY `code` (`code`)
    ) ENGINE=MyISAM DEFAULT CHARSET=utf8",
    "CREATE TABLE `{$prefix}sendex_queue` (
        `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
        `newsletter_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
        `subscriber_id` INT(10) UNSIGNED NULL DEFAULT 0,
        `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `email_to` VARCHAR(255) NULL DEFAULT '',
        `email_subject` VARCHAR(255) NULL DEFAULT '',
        `email_body` TEXT NULL,
        `email_from` VARCHAR(255) NULL DEFAULT '',
        `email_from_name` VARCHAR(255) NULL DEFAULT '',
        `email_reply` VARCHAR(255) NULL DEFAULT '',
        `hash` CHAR(40) NULL DEFAULT '',
        PRIMARY KEY (`id`),
        KEY `newsletter_id` (`newsletter_id`),
        KEY `user_id` (`subscriber_id`),
        KEY `timestamp` (`timestamp`),
        UNIQUE KEY `hash` (`hash`)
    ) ENGINE=MyISAM DEFAULT CHARSET=utf8",
);

foreach ($ddl as $sql) {
    $pdo->exec($sql);
}

/* ------------------------------------------------------------------ legacy data */

$statement = $pdo->prepare(
    "INSERT INTO `{$prefix}sendex_newsletters`
        (`id`, `name`, `description`, `active`, `template`, `image`, `email_subject`,
         `email_from`, `email_from_name`, `email_reply`)
     VALUES
        (1, 'Legacy Newsletter', 'Sendex 1.1.3 fixture', 1, ?, '', 'Legacy subject',
         'legacy@example.com', 'Legacy', 'legacy@example.com'),
        (2, 'Legacy Inactive', '', 0, ?, '', 'Legacy subject 2',
         'legacy@example.com', 'Legacy', 'legacy@example.com')"
);
$statement->execute(array($templateId, $templateId));

$statement = $pdo->prepare(
    "INSERT INTO `{$prefix}sendex_subscribers` (`id`, `newsletter_id`, `user_id`, `email`, `code`)
     VALUES
        (1, 1, ?, ?, 'legacy-code-admin'),
        (2, 1, 0, ?, 'legacy-code-guest-duplicate'),
        (3, 1, 0, 'guest@example.com', 'legacy-code-guest'),
        (4, 2, 0, 'Other@Example.COM', 'legacy-code-other')"
);
$statement->execute(array($adminId, $adminEmail, $adminEmail));

$statement = $pdo->prepare(
    "INSERT INTO `{$prefix}sendex_queue`
        (`id`, `newsletter_id`, `subscriber_id`, `email_to`, `email_subject`, `email_body`,
         `email_from`, `email_from_name`, `email_reply`, `hash`)
     VALUES
        (1, 1, 2, ?, 'Legacy subject', '<p>legacy body</p>',
         'legacy@example.com', 'Legacy', 'legacy@example.com', 'legacy-hash-1'),
        (2, 1, 1, ?, 'Legacy subject', '',
         'legacy@example.com', 'Legacy', 'legacy@example.com', 'legacy-hash-2'),
        (3, 1, 0, 'guest@example.com', 'Legacy subject', '',
         'legacy@example.com', 'Legacy', 'legacy@example.com', 'legacy-hash-3'),
        (4, 999, 0, 'orphan@example.com', 'Legacy subject', '',
         'legacy@example.com', 'Legacy', 'legacy@example.com', 'legacy-hash-4')"
);
$statement->execute(array($adminEmail, $adminEmail));

/* ------------------------------------------------------------------ legacy elements */

require_once it_repo_root() . '/core/components/sendex/model/sendex/sxstockchunkupgrade.class.php';

$reflection = new ReflectionClass('sxStockChunkUpgrade');
$legacyProperty = $reflection->getProperty('legacy');
$legacyProperty->setAccessible(true);
/** @var array<string,array<int,string>> $legacyChunks */
$legacyChunks = $legacyProperty->getValue();

$chunks = array(
    'tpl.Sendex.subscribe.auth' => $legacyChunks['tpl.Sendex.subscribe.auth'][0],
    'tpl.Sendex.subscribe.guest' => $legacyChunks['tpl.Sendex.subscribe.guest'][0],
    // Customized: must survive the upgrade untouched and trigger the #166 warning.
    'tpl.Sendex.unsubscribe' => '<p>legacy custom unsubscribe chunk</p>',
    'tpl.Sendex.activate' => '<p>legacy activate chunk</p>',
);

foreach ($chunks as $name => $content) {
    $chunk = $modx->newObject('modChunk');
    $chunk->fromArray(array(
        'name' => $name,
        'description' => '',
        'snippet' => $content,
        'category' => 0,
        'static' => 0,
        'static_file' => '',
        'source' => 1,
    ), '', true, true);
    if (!$chunk->save()) {
        it_abort('Cannot create legacy chunk ' . $name);
    }
}

$namespace = $modx->newObject('modNamespace');
$namespace->fromArray(array(
    'name' => 'sendex',
    'path' => '{core_path}components/sendex/',
    'assets_path' => '{assets_path}components/sendex/',
), '', true, true);
if (!$namespace->save()) {
    it_abort('Cannot create the legacy sendex namespace');
}

/* Legacy manager menu with stale package-owned fields and user-managed ordering. */
$menu = $modx->newObject('modMenu');
$menu->fromArray(array(
    'text' => 'sendex',
    'parent' => 'tools',
    'description' => 'legacy sendex menu',
    'icon' => 'images/icons/plugin.gif',
    'menuindex' => 7,
    'params' => '',
    'handler' => '',
    'permissions' => 'legacy_permission',
), '', true, true);
if (it_modx_major($modx) < 3) {
    $legacyAction = $modx->newObject('modAction');
    $legacyAction->fromArray(array(
        'namespace' => 'sendex',
        'parent' => 0,
        'controller' => 'home',
        'haslayout' => 1,
        'lang_topics' => 'sendex:default',
        'assets' => '',
    ), '', true, true);
    if (!$legacyAction->save()) {
        it_abort('Cannot create the legacy sendex menu action');
    }
    $menu->set('action', $legacyAction->get('id'));
} else {
    $menu->set('action', 'home');
    $menu->set('namespace', 'sendex');
}
if (!$menu->save()) {
    it_abort('Cannot create the legacy sendex menu');
}

/* ------------------------------------------------------------------ installed package */

$package = it_transport_package($modx, 'sendex-1.1.3-pl');
$package->set('installed', date('Y-m-d H:i:s'));
if (!$package->save()) {
    it_abort('Cannot create the legacy transport package row');
}

echo json_encode(
    array(
        'admin_id' => $adminId,
        'admin_email' => $adminEmail,
        'template_id' => $templateId,
        'legacy_signature' => 'sendex-1.1.3-pl',
    ),
    JSON_UNESCAPED_SLASHES
) . PHP_EOL;
