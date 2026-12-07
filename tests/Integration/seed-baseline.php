<?php

/**
 * Deterministic baseline for the connector and cron scenarios (#175).
 *
 * Points MODX mail at the SMTP sink, raises the log level so MODX records deprecations,
 * and creates the template queue bodies are rendered from. Idempotent: safe to run again.
 */

require_once __DIR__ . '/lib.php';

$modx = it_modx();

$settings = array(
    'mail_use_smtp' => '1',
    'mail_smtp_hosts' => '127.0.0.1',
    'mail_smtp_port' => (string) it_env('SENDEX_IT_SMTP_PORT', '1025'),
    'mail_smtp_auth' => '0',
    'mail_smtp_user' => '',
    'mail_smtp_pass' => '',
    'mail_smtp_prefix' => '',
    'mail_smtp_secure' => '',
    'mail_smtp_autotls' => '0',
    'mail_charset' => 'UTF-8',
    // WARN (3) is the level MODX logs deprecations with; INFO (4) also keeps resolver output.
    'log_level' => '4',
    'log_target' => 'FILE',
);

foreach ($settings as $key => $value) {
    $setting = $modx->getObject('modSystemSetting', array('key' => $key));
    if (!is_object($setting)) {
        $setting = $modx->newObject('modSystemSetting');
        $setting->set('key', $key);
        $setting->set('namespace', 'core');
        $setting->set('xtype', 'textfield');
        $setting->set('area', 'mail');
    }
    $setting->set('value', $value);
    if (!$setting->save()) {
        it_abort('Cannot save system setting ' . $key);
    }
}

$templateName = 'Sendex IT Template';
$content = '<html><body>'
    . '<p>Sendex integration marker</p>'
    . '<p>Recipient: [[+subscriber.email]]</p>'
    . '<p>Unsubscribe: [[+unsubscribe_url]]</p>'
    . '</body></html>';

$template = $modx->getObject('modTemplate', array('templatename' => $templateName));
if (!is_object($template)) {
    $template = $modx->newObject('modTemplate');
    $template->set('templatename', $templateName);
    $template->set('description', 'Sendex integration template (#175)');
    $template->set('category', 0);
}
$template->set('content', $content);
if (!$template->save()) {
    it_abort('Cannot save template ' . $templateName);
}

it_clear_cache();

$admin = it_admin_user();

echo json_encode(
    array(
        'template_id' => (int) $template->get('id'),
        'admin_id' => $admin['id'],
        'admin_email' => $admin['email'],
        'smtp_port' => it_env('SENDEX_IT_SMTP_PORT', '1025'),
    ),
    JSON_UNESCAPED_SLASHES
) . PHP_EOL;
