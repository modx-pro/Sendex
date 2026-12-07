<?php

/**
 * Assert the rows prepared by prepare-cron-queue.php survived an install or upgrade (#175).
 *
 * Usage: php assert-data-intact.php --expect-queue=present|empty
 */

require_once __DIR__ . '/lib.php';

$expectQueue = 'present';
foreach ($argv as $argument) {
    if (strpos($argument, '--expect-queue=') === 0) {
        $expectQueue = substr($argument, strlen('--expect-queue='));
    }
}
if ($expectQueue !== 'present' && $expectQueue !== 'empty') {
    it_abort('Unknown --expect-queue: ' . $expectQueue);
}

$stateFile = it_mail_dir() . '/cron-state.json';
if (!is_file($stateFile)) {
    it_abort('cron-state.json not found at ' . $stateFile);
}
$state = json_decode((string) file_get_contents($stateFile), true);
if (!is_array($state)) {
    it_abort('cron-state.json is not valid JSON');
}

$newsletterId = (int) $state['newsletter_id'];
$subscriberId = (int) $state['subscriber_id'];

$newsletter = it_one(
    'SELECT id, name, email_subject, template, active FROM ' . it_table('sendex_newsletters')
    . ' WHERE id = ?',
    array($newsletterId)
);
if (it_check($newsletter !== null, 'newsletter row survived')) {
    it_equals($state['newsletter_name'], (string) $newsletter['name'], 'newsletter name unchanged');
    it_equals($state['subject'], (string) $newsletter['email_subject'], 'newsletter subject unchanged');
    it_equals((int) $state['template_id'], (int) $newsletter['template'], 'newsletter template unchanged');
    it_equals(1, (int) $newsletter['active'], 'newsletter is still active');
}

$subscriber = it_one(
    'SELECT id, email, user_id, code FROM ' . it_table('sendex_subscribers') . ' WHERE id = ?',
    array($subscriberId)
);
if (it_check($subscriber !== null, 'subscriber row survived')) {
    it_equals(
        strtolower((string) $state['email']),
        strtolower((string) $subscriber['email']),
        'subscriber email unchanged'
    );
    it_equals((int) $state['user_id'], (int) $subscriber['user_id'], 'subscriber user_id unchanged');
    it_check((string) $subscriber['code'] !== '', 'subscriber keeps its unsubscribe code');
}

if ($expectQueue === 'empty') {
    it_equals(
        0,
        (int) it_scalar(
            'SELECT COUNT(*) FROM ' . it_table('sendex_queue') . ' WHERE newsletter_id = ?',
            array($newsletterId)
        ),
        'no pending queue rows remain'
    );
} else {
    foreach ($state['queue_ids'] as $queueId) {
        $row = it_one(
            'SELECT id, subscriber_id, email_to FROM ' . it_table('sendex_queue') . ' WHERE id = ?',
            array((int) $queueId)
        );
        if (!it_check($row !== null, 'queue row ' . $queueId . ' survived')) {
            continue;
        }
        it_equals(
            $subscriberId,
            (int) $row['subscriber_id'],
            'queue row ' . $queueId . ' still points at the subscriber'
        );
        it_equals(
            strtolower((string) $state['email']),
            strtolower((string) $row['email_to']),
            'queue row ' . $queueId . ' recipient unchanged'
        );
    }
}

$duplicates = it_all(
    'SELECT version, COUNT(*) AS total FROM ' . it_table('sendex_migrations')
    . ' GROUP BY version HAVING total > 1'
);
it_check($duplicates === array(), 'no duplicated migration rows');

exit(it_summary('assert-data-intact (' . $expectQueue . ' queue)'));
