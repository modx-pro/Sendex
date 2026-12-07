<?php

/**
 * Connector health check after an install, reinstall or upgrade (#175).
 *
 * Proves the shipped connector.php still boots and answers read actions for the rows
 * prepared earlier in the scenario.
 */

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/http-client.php';

$baseUrl = 'http://127.0.0.1:' . it_env('SENDEX_IT_HTTP_PORT', '8080');
$cookieFile = sys_get_temp_dir() . '/sendex-it-health-' . getmypid() . '.txt';

$stateFile = it_mail_dir() . '/cron-state.json';
if (!is_file($stateFile)) {
    it_abort('cron-state.json not found at ' . $stateFile);
}
$state = json_decode((string) file_get_contents($stateFile), true);
if (!is_array($state)) {
    it_abort('cron-state.json is not valid JSON');
}
$newsletterId = (int) $state['newsletter_id'];

$client = new ItHttpClient($baseUrl, $cookieFile);
$loginJson = null;
$login = null;
foreach (array('Security/Login', 'security/login') as $loginAction) {
    $login = $client->post(
        '/connectors/index.php',
        array(
            'action' => $loginAction,
            'username' => it_env('SENDEX_IT_ADMIN_USER', 'admin'),
            'password' => it_env('SENDEX_IT_ADMIN_PASS', 'AdminAdmin1'),
            'login_context' => 'mgr',
        )
    );
    $loginJson = $login->json();
    if (is_array($loginJson) && !empty($loginJson['success'])) {
        break;
    }
}
it_check(
    is_array($loginJson) && !empty($loginJson['success']),
    'manager login succeeds',
    'status ' . $login->status() . ' body ' . substr($login->body(), 0, 400)
);

$token = isset($loginJson['object']['token']) ? (string) $loginJson['object']['token'] : '';
it_check($token !== '', 'login returns the manager user token');
if ($token === '') {
    exit(it_summary('connector-health'));
}

$list = $client->post(
    '/assets/components/sendex/connector.php',
    array('action' => 'mgr/newsletter/getlist', 'start' => 0, 'limit' => 50),
    array('modAuth' => $token)
);
$listJson = $list->json();
it_check(
    is_array($listJson) && isset($listJson['success']) && $listJson['success'] === true,
    'mgr/newsletter/getlist answers',
    'status ' . $list->status() . ' body ' . substr($list->body(), 0, 400)
);

$found = false;
if (isset($listJson['results']) && is_array($listJson['results'])) {
    foreach ($listJson['results'] as $row) {
        if (isset($row['id']) && (int) $row['id'] === $newsletterId) {
            $found = true;
        }
    }
}
it_check($found, 'prepared newsletter is listed after the install');

$queue = $client->post(
    '/assets/components/sendex/connector.php',
    array('action' => 'mgr/queue/getlist', 'start' => 0, 'limit' => 50),
    array('modAuth' => $token)
);
$queueJson = $queue->json();
it_check(
    is_array($queueJson) && isset($queueJson['success']) && $queueJson['success'] === true,
    'mgr/queue/getlist answers',
    'status ' . $queue->status() . ' body ' . substr($queue->body(), 0, 400)
);

exit(it_summary('connector-health'));
