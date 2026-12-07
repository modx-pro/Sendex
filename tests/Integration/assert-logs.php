<?php

/**
 * Log gate for a scenario (#175).
 *
 * Fails on:
 *  - PHP deprecations raised inside Sendex files (prepend JSONL, PHP error log, MODX log),
 *  - Sendex ERROR lines in the MODX log,
 *  - resolver / migration / mail failure markers.
 * MODX core deprecations are reported as warnings only: core 2.8 is not deprecation free
 * on modern PHP and is not owned by this package.
 */

require_once __DIR__ . '/lib.php';

$deprecations = array();

$jsonl = it_env('SENDEX_IT_DEPRECATION_LOG');
if ($jsonl !== null && is_file($jsonl)) {
    $content = file($jsonl, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach (is_array($content) ? $content : array() as $line) {
        $entry = json_decode($line, true);
        if (!is_array($entry) || !isset($entry['file'])) {
            continue;
        }
        $deprecations[] = array(
            'source' => 'php-deprecation-log',
            'text' => $entry['message'] . ' @ ' . $entry['file'] . ':' . $entry['line'],
            'sendex' => it_is_sendex_path((string) $entry['file']),
        );
    }
}

$phpErrorLog = it_env('SENDEX_IT_PHP_ERROR_LOG');
if ($phpErrorLog !== null && is_file($phpErrorLog)) {
    $content = file($phpErrorLog, FILE_IGNORE_NEW_LINES);
    foreach (is_array($content) ? $content : array() as $line) {
        if (stripos($line, 'deprecated') === false) {
            continue;
        }
        $deprecations[] = array(
            'source' => 'php-error-log',
            'text' => $line,
            'sendex' => it_is_sendex_path($line),
        );
    }
}

foreach (it_log_lines() as $line) {
    if (stripos($line, 'deprecated') === false) {
        continue;
    }
    $deprecations[] = array(
        'source' => 'modx-log',
        'text' => $line,
        'sendex' => it_is_sendex_path($line),
    );
}

$sendexDeprecations = array();
$foreignDeprecations = array();
foreach ($deprecations as $entry) {
    if ($entry['sendex']) {
        $sendexDeprecations[] = $entry['source'] . ': ' . $entry['text'];
        continue;
    }
    $foreignDeprecations[] = $entry['source'] . ': ' . $entry['text'];
}

it_check(
    $sendexDeprecations === array(),
    'no PHP deprecations from Sendex files',
    implode(' | ', array_slice($sendexDeprecations, 0, 5))
);

if ($foreignDeprecations !== array()) {
    it_warn(
        count($foreignDeprecations) . ' deprecations outside Sendex (MODX core / vendor), not enforced'
    );
    foreach (array_slice($foreignDeprecations, 0, 3) as $sample) {
        echo '       ' . $sample . PHP_EOL;
    }
}

$sendexErrors = array();
foreach (it_log_lines() as $line) {
    if (strpos($line, '[Sendex]') === false) {
        continue;
    }
    if (strpos($line, '(ERROR') !== false || stripos($line, 'FAILED') !== false) {
        $sendexErrors[] = $line;
    }
}

it_check(
    $sendexErrors === array(),
    'no Sendex errors in the MODX log',
    implode(' | ', array_slice($sendexErrors, 0, 5))
);

$markers = array(
    'Database migrations FAILED',
    'Migration error:',
    'xPDOVehicle resolver failed',
    'An error occurred while trying to send the email',
);
foreach ($markers as $marker) {
    it_check(!it_log_contains($marker), 'MODX log has no "' . $marker . '"');
}

exit(it_summary('assert-logs'));
