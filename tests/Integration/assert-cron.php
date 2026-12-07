<?php

/**
 * Assert the installed cron/send.php delivered the prepared queue rows (#175).
 */

require_once __DIR__ . '/lib.php';

/**
 * @param string $raw Raw message
 * @return array<string,string> Header name (lower case) => value
 */
function it_parse_headers($raw)
{
    $split = preg_split("/\r?\n\r?\n/", $raw, 2);
    $headerBlock = $split[0];
    $headers = array();

    foreach (preg_split("/\r?\n/", $headerBlock) as $line) {
        if (preg_match('/^([A-Za-z0-9\-]+):\s*(.*)$/', $line, $matches) !== 1) {
            continue;
        }
        $headers[strtolower($matches[1])] = trim($matches[2]);
    }

    return $headers;
}

/**
 * @param string $raw Raw message
 * @return string Decoded body
 */
function it_decode_body($raw)
{
    $split = preg_split("/\r?\n\r?\n/", $raw, 2);
    $body = isset($split[1]) ? $split[1] : '';
    $headers = it_parse_headers($raw);
    $encoding = isset($headers['content-transfer-encoding'])
        ? strtolower($headers['content-transfer-encoding'])
        : '';

    if ($encoding === 'quoted-printable') {
        return quoted_printable_decode($body);
    }
    if ($encoding === 'base64') {
        $decoded = base64_decode($body, true);

        return $decoded === false ? $body : $decoded;
    }

    return $body;
}

$mailDir = it_mail_dir();
$stateFile = $mailDir . '/cron-state.json';
if (!is_file($stateFile)) {
    it_abort('cron-state.json not found at ' . $stateFile . ' (run prepare-cron-queue.php first)');
}

$state = json_decode((string) file_get_contents($stateFile), true);
if (!is_array($state)) {
    it_abort('cron-state.json is not valid JSON');
}

$newsletterId = (int) $state['newsletter_id'];
$email = (string) $state['email'];
$subject = (string) $state['subject'];

it_equals(
    0,
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_table('sendex_queue') . ' WHERE newsletter_id = ?',
        array($newsletterId)
    ),
    'cron consumed the pending queue rows'
);

$lines = array();
$envelope = $mailDir . '/envelope.jsonl';
if (is_file($envelope)) {
    $content = file($envelope, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $lines = is_array($content) ? $content : array();
}
$newLines = array_slice($lines, (int) $state['before']);

$messages = array();
foreach ($newLines as $line) {
    $entry = json_decode($line, true);
    if (!is_array($entry) || !isset($entry['file'])) {
        continue;
    }
    $file = $mailDir . '/' . $entry['file'];
    if (!it_check(is_file($file), 'SMTP sink wrote ' . $entry['file'])) {
        continue;
    }
    $raw = (string) file_get_contents($file);
    $headers = it_parse_headers($raw);
    $messages[] = array(
        'to' => isset($entry['to']) && is_array($entry['to']) ? implode(',', $entry['to']) : '',
        'subject' => isset($headers['subject']) ? $headers['subject'] : '',
        'body' => it_decode_body($raw),
    );
}

it_check(
    $messages !== array(),
    'cron delivered at least one message through the SMTP sink',
    'messages: ' . count($messages)
);

$matched = null;
foreach ($messages as $message) {
    if (strcasecmp($message['to'], $email) === 0) {
        $matched = $message;
        break;
    }
}

if (it_check($matched !== null, 'cron message was addressed to the subscriber', 'expected ' . $email)) {
    it_contains($subject, $matched['subject'], 'cron message subject');
    it_contains('Sendex integration marker', $matched['body'], 'cron body was rendered from the template');
    it_contains($email, $matched['body'], 'cron body carries the recipient placeholder');
    it_contains('Unsubscribe:', $matched['body'], 'cron body carries the unsubscribe link');
}

$exitArg = it_env('SENDEX_IT_CRON_EXIT');
if ($exitArg !== null) {
    it_equals('0', $exitArg, 'cron exited successfully with the config path argument');
}
$exitEnv = it_env('SENDEX_IT_CRON_ENV_EXIT');
if ($exitEnv !== null) {
    it_equals('0', $exitEnv, 'cron exited successfully with MODX_CONFIG_CORE');
}

$cronOutputs = array(
    'cron (arg)' => it_env('SENDEX_IT_CRON_OUTPUT'),
    'cron (MODX_CONFIG_CORE)' => it_env('SENDEX_IT_CRON_OUTPUT_ENV'),
);
foreach ($cronOutputs as $label => $output) {
    if ($output === null || !is_file($output)) {
        continue;
    }
    $text = (string) file_get_contents($output);
    it_check(
        strpos($text, 'config.core.php not found') === false,
        $label . ' resolved config.core.php',
        $text
    );
    it_check(
        stripos($text, 'Fatal error') === false && stripos($text, 'PHP Warning') === false,
        $label . ' produced no PHP errors',
        $text
    );
}

it_check(
    !it_log_contains('An error occurred while trying to send the email'),
    'MODX log has no mail send errors'
);

exit(it_summary('assert-cron'));
