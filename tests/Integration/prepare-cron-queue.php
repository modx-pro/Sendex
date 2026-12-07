<?php

/**
 * Queue pending rows for the installed cron script to deliver (#175).
 *
 * Also snapshots the SMTP sink state so assert-cron.php only inspects the messages this
 * run produced.
 */

require_once __DIR__ . '/lib.php';

$modx = it_modx();
it_boot_sendex($modx);

$admin = it_admin_user();
$templateId = it_template_id();
$name = 'Sendex IT Cron';
$subject = 'Sendex IT cron subject';

$newsletter = $modx->getObject('sxNewsletter', array('name' => $name));
if (!is_object($newsletter)) {
    $newsletter = $modx->newObject('sxNewsletter');
}
$newsletter->fromArray(array(
    'name' => $name,
    'description' => 'Integration newsletter for cron (#175)',
    'active' => 1,
    'template' => $templateId,
    'email_subject' => $subject,
    'email_from' => 'sender@example.com',
    'email_from_name' => 'Sendex IT',
    'email_reply' => 'reply@example.com',
), '', true, true);

if (!$newsletter->save()) {
    it_abort('Cannot save newsletter ' . $name);
}

if (!$newsletter->isSubscribed($admin['id'], $admin['email'])) {
    $result = $newsletter->subscribe($admin['id'], $admin['email'], 'mgr');
    if ($result !== true) {
        it_abort('Cannot subscribe the admin user: ' . it_export($result));
    }
}

$created = $newsletter->addQueues();
it_check(is_int($created) && $created >= 1, 'addQueues() created queue rows', 'got ' . it_export($created));

$newsletterId = (int) $newsletter->get('id');
$subscriberId = (int) $newsletter->isSubscribed($admin['id'], $admin['email']);
it_check($subscriberId > 0, 'admin subscriber row exists');

$rows = it_all(
    'SELECT id, subscriber_id, email_to, email_subject FROM ' . it_table('sendex_queue')
    . ' WHERE newsletter_id = ? ORDER BY id',
    array($newsletterId)
);
$queueIds = array();
foreach ($rows as $row) {
    $queueIds[] = (int) $row['id'];
}
it_check($queueIds !== array(), 'pending queue rows exist before the cron run');

$mailDir = it_mail_dir();
if (!is_dir($mailDir)) {
    mkdir($mailDir, 0777, true);
}

$before = 0;
$envelope = $mailDir . '/envelope.jsonl';
if (is_file($envelope)) {
    $lines = file($envelope, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $before = is_array($lines) ? count($lines) : 0;
}

$state = array(
    'before' => $before,
    'newsletter_id' => $newsletterId,
    'newsletter_name' => $name,
    'subject' => $subject,
    'template_id' => $templateId,
    'subscriber_id' => $subscriberId,
    'email' => $admin['email'],
    'user_id' => $admin['id'],
    'queue_ids' => $queueIds,
);
file_put_contents(
    $mailDir . '/cron-state.json',
    json_encode($state, JSON_UNESCAPED_SLASHES) . PHP_EOL
);

echo json_encode($state, JSON_UNESCAPED_SLASHES) . PHP_EOL;

exit(it_summary('prepare-cron-queue'));
