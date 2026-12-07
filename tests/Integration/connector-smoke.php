<?php

/**
 * Call every Sendex manager connector action over HTTP against the installed MODX (#175).
 *
 * Covers all 19 mgr actions (newsletter, subscriber, queue) plus the two access guards:
 * an anonymous call and a call without the MODAUTH token must both be rejected.
 */

require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/http-client.php';

$baseUrl = 'http://127.0.0.1:' . it_env('SENDEX_IT_HTTP_PORT', '8080');
$cookieFile = sys_get_temp_dir() . '/sendex-it-cookies-' . getmypid() . '.txt';
$admin = it_admin_user();
$templateId = it_template_id();

$connectorPath = '/assets/components/sendex/connector.php';

/**
 * @param ItHttpClient $client
 * @param string $token Manager user token sent as HTTP_MODAUTH
 * @param string $action
 * @param array<string,mixed> $fields
 * @param bool $expectSuccess
 * @return array<string,mixed>
 */
function call_action(ItHttpClient $client, $token, $action, array $fields = array(), $expectSuccess = true)
{
    $fields['action'] = $action;
    $response = $client->post(
        '/assets/components/sendex/connector.php',
        $fields,
        array('modAuth' => $token)
    );
    $json = $response->json();
    $success = is_array($json) && isset($json['success']) && $json['success'] === true;

    it_check(
        $success === $expectSuccess,
        'action ' . $action . ($expectSuccess ? ' succeeds' : ' is rejected'),
        'status ' . $response->status() . ' body ' . substr($response->body(), 0, 400)
    );

    return is_array($json) ? $json : array();
}

/**
 * @param string $newsletterId
 * @return int[] Pending queue row ids of one newsletter
 */
function queue_ids($newsletterId)
{
    $rows = it_all(
        'SELECT id FROM ' . it_table('sendex_queue') . ' WHERE newsletter_id = ? ORDER BY id',
        array($newsletterId)
    );

    $ids = array();
    foreach ($rows as $row) {
        $ids[] = (int) $row['id'];
    }

    return $ids;
}

/**
 * @param array<string,mixed> $response
 * @param string $key
 * @return int
 */
function response_count(array $response, $key)
{
    return isset($response['object'][$key]) ? (int) $response['object'][$key] : 0;
}

/**
 * @return int Number of SMTP envelope lines captured by the sink.
 */
function it_mail_envelope_count()
{
    $dir = it_env('SENDEX_IT_MAIL_DIR');
    if ($dir === null) {
        return 0;
    }
    $file = $dir . '/envelope.jsonl';
    if (!is_file($file)) {
        return 0;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return is_array($lines) ? count($lines) : 0;
}

/* ------------------------------------------------------------------ login */

$client = new ItHttpClient($baseUrl, $cookieFile);
$loginActions = array('Security/Login', 'security/login');
$loginJson = null;
$login = null;
foreach ($loginActions as $loginAction) {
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

// MODX authenticates connector calls with the per-session user token, not with site_id.
$token = isset($loginJson['object']['token']) ? (string) $loginJson['object']['token'] : '';
it_check($token !== '', 'login returns the manager user token');
if ($token === '') {
    exit(it_summary('connector-smoke'));
}

/* ------------------------------------------------------------------ access guards */

$anonymous = new ItHttpClient($baseUrl, $cookieFile . '.anonymous');
$rejected = $anonymous->post(
    $connectorPath,
    array('action' => 'mgr/newsletter/getlist'),
    array('modAuth' => $token)
);
$anonymousJson = $rejected->json();
it_check(
    $rejected->status() === 401
    || (is_array($anonymousJson) && isset($anonymousJson['success']) && $anonymousJson['success'] === false),
    'anonymous connector call is rejected',
    'status ' . $rejected->status() . ' body ' . substr($rejected->body(), 0, 400)
);

$noToken = $client->post($connectorPath, array('action' => 'mgr/newsletter/getlist'));
$noTokenJson = $noToken->json();
it_check(
    $noToken->status() === 401
    || (is_array($noTokenJson) && isset($noTokenJson['success']) && $noTokenJson['success'] === false),
    'connector call without HTTP_MODAUTH is rejected',
    'status ' . $noToken->status() . ' body ' . substr($noToken->body(), 0, 400)
);

/* ------------------------------------------------------------------ newsletter CRUD */

$name = 'Sendex IT Connector';
$subject = 'Sendex IT connector subject';

call_action($client, $token, 'mgr/newsletter/create', array(
    'name' => $name,
    'template' => $templateId,
    'active' => 1,
    'description' => 'Integration newsletter (#175)',
    'email_subject' => $subject,
    'email_from' => 'sender@example.com',
    'email_from_name' => 'Sendex IT',
    'email_reply' => 'reply@example.com',
));

$newsletterId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_newsletters') . ' WHERE name = ?',
    array($name)
);
it_check($newsletterId > 0, 'mgr/newsletter/create stored the newsletter');
if ($newsletterId <= 0) {
    exit(it_summary('connector-smoke'));
}

$get = call_action($client, $token, 'mgr/newsletter/get', array('id' => $newsletterId));
it_equals(
    $newsletterId,
    isset($get['object']['id']) ? (int) $get['object']['id'] : 0,
    'mgr/newsletter/get returns the newsletter'
);

$list = call_action($client, $token, 'mgr/newsletter/getlist', array(
    'query' => $name,
    'start' => 0,
    'limit' => 20,
));
$listed = false;
if (isset($list['results']) && is_array($list['results'])) {
    foreach ($list['results'] as $row) {
        if (isset($row['id']) && (int) $row['id'] === $newsletterId) {
            $listed = true;
        }
    }
}
it_check($listed, 'mgr/newsletter/getlist returns the newsletter');

$updatedSubject = $subject . ' updated';
call_action($client, $token, 'mgr/newsletter/update', array(
    'id' => $newsletterId,
    'name' => $name,
    'template' => $templateId,
    'active' => 1,
    'email_subject' => $updatedSubject,
));
it_equals(
    $updatedSubject,
    (string) it_scalar(
        'SELECT email_subject FROM ' . it_table('sendex_newsletters') . ' WHERE id = ?',
        array($newsletterId)
    ),
    'mgr/newsletter/update persisted the new subject'
);

call_action($client, $token, 'mgr/newsletter/disable', array('ids' => $newsletterId));
it_equals(
    0,
    (int) it_scalar(
        'SELECT active FROM ' . it_table('sendex_newsletters') . ' WHERE id = ?',
        array($newsletterId)
    ),
    'mgr/newsletter/disable deactivated the newsletter'
);

call_action($client, $token, 'mgr/newsletter/enable', array('ids' => $newsletterId));
it_equals(
    1,
    (int) it_scalar(
        'SELECT active FROM ' . it_table('sendex_newsletters') . ' WHERE id = ?',
        array($newsletterId)
    ),
    'mgr/newsletter/enable reactivated the newsletter'
);

/* ------------------------------------------------------------------ subscribers */

call_action($client, $token, 'mgr/newsletter/subscriber/create', array(
    'user_id' => $admin['id'],
    'newsletter_id' => $newsletterId,
));
$subscriberId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_subscribers')
    . ' WHERE newsletter_id = ? AND LOWER(email) = LOWER(?)',
    array($newsletterId, $admin['email'])
);
it_check($subscriberId > 0, 'mgr/newsletter/subscriber/create stored the subscriber');

$subscribers = call_action($client, $token, 'mgr/newsletter/subscriber/getlist', array(
    'newsletter_id' => $newsletterId,
    'query' => $admin['email'],
    'start' => 0,
    'limit' => 20,
));
$subscriberListed = false;
if (isset($subscribers['results']) && is_array($subscribers['results'])) {
    foreach ($subscribers['results'] as $row) {
        if (isset($row['id']) && (int) $row['id'] === $subscriberId) {
            $subscriberListed = true;
        }
    }
}
it_check($subscriberListed, 'mgr/newsletter/subscriber/getlist returns the subscriber');

$groupNewsletter = call_action($client, $token, 'mgr/newsletter/create', array(
    'name' => 'sendex-it-group',
    'template' => $templateId,
    'email_subject' => 'Sendex IT group',
    'email_from' => $admin['email'],
    'email_from_name' => 'Sendex IT',
    'email_reply' => $admin['email'],
    'active' => 1,
));
$groupNewsletterId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_newsletters') . ' WHERE name = ? ORDER BY id DESC LIMIT 1',
    array('sendex-it-group')
);
it_check($groupNewsletterId > 0, 'group-add fixture newsletter exists');

$beforeGroupSubscribers = (int) it_scalar(
    'SELECT COUNT(*) FROM ' . it_table('sendex_subscribers') . ' WHERE newsletter_id = ?',
    array($groupNewsletterId)
);
it_equals(0, $beforeGroupSubscribers, 'group-add fixture newsletter starts with no subscribers');

call_action($client, $token, 'mgr/newsletter/subscriber/add_group', array(
    'group_id' => 1,
    'newsletter_id' => $groupNewsletterId,
));

$groupSubscriberId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_subscribers')
    . ' WHERE newsletter_id = ? AND LOWER(email) = LOWER(?)',
    array($groupNewsletterId, $admin['email'])
);
it_check($groupSubscriberId > 0, 'mgr/newsletter/subscriber/add_group subscribed group members');

$export = call_action($client, $token, 'mgr/newsletter/subscriber/export', array(
    'newsletter_id' => $newsletterId,
));
it_contains(
    $admin['email'],
    isset($export['object']['csv']) ? (string) $export['object']['csv'] : '',
    'mgr/newsletter/subscriber/export contains the subscriber email'
);

/* ------------------------------------------------------------------ queue */

$added = call_action($client, $token, 'mgr/queue/add', array('newsletter_id' => $newsletterId));
it_check(response_count($added, 'count') >= 1, 'mgr/queue/add queued at least one row');

$queueList = call_action($client, $token, 'mgr/queue/getlist', array(
    'query' => $admin['email'],
    'start' => 0,
    'limit' => 20,
));
$queuedIds = array();
if (isset($queueList['results']) && is_array($queueList['results'])) {
    foreach ($queueList['results'] as $row) {
        if (isset($row['id'])) {
            $queuedIds[] = (int) $row['id'];
        }
    }
}
it_check($queuedIds !== array(), 'mgr/queue/getlist returns pending rows');

$beforeSent = it_mail_envelope_count();
$sent = call_action($client, $token, 'mgr/queue/send', array(
    'ids' => implode(',', $queuedIds),
));
it_check(response_count($sent, 'sent') >= 1, 'mgr/queue/send delivered the selected rows');
it_equals(
    $beforeSent + response_count($sent, 'sent'),
    it_mail_envelope_count(),
    'mgr/queue/send delivered through the SMTP sink'
);

call_action($client, $token, 'mgr/queue/add', array('newsletter_id' => $newsletterId));
$beforeSentAll = it_mail_envelope_count();
$sentAll = call_action($client, $token, 'mgr/queue/send_all');
it_check(response_count($sentAll, 'sent') >= 1, 'mgr/queue/send_all delivered pending rows');
it_equals(
    $beforeSentAll + response_count($sentAll, 'sent'),
    it_mail_envelope_count(),
    'mgr/queue/send_all delivered through the SMTP sink'
);

call_action($client, $token, 'mgr/queue/add', array('newsletter_id' => $newsletterId));
$removeIds = queue_ids($newsletterId);
it_check($removeIds !== array(), 'queue rows exist before mgr/queue/remove');
call_action($client, $token, 'mgr/queue/remove', array('ids' => implode(',', $removeIds)));
it_equals(0, count(queue_ids($newsletterId)), 'mgr/queue/remove deleted the selected rows');

call_action($client, $token, 'mgr/queue/add', array('newsletter_id' => $newsletterId));
call_action($client, $token, 'mgr/queue/remove_all');
it_equals(
    0,
    (int) it_scalar('SELECT COUNT(*) FROM ' . it_table('sendex_queue')),
    'mgr/queue/remove_all emptied the queue'
);

/* ------------------------------------------------------------------ newsletter send + cleanup */

$secondName = $name . ' Send';
call_action($client, $token, 'mgr/newsletter/create', array(
    'name' => $secondName,
    'template' => $templateId,
    'active' => 1,
    'email_subject' => 'Sendex IT send subject',
));
$secondId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_newsletters') . ' WHERE name = ?',
    array($secondName)
);
it_check($secondId > 0, 'second newsletter created for mgr/newsletter/send');

call_action($client, $token, 'mgr/newsletter/subscriber/create', array(
    'user_id' => $admin['id'],
    'newsletter_id' => $secondId,
));
$secondSubscriberId = (int) it_scalar(
    'SELECT id FROM ' . it_table('sendex_subscribers') . ' WHERE newsletter_id = ?',
    array($secondId)
);

$beforeNewsletterSend = it_mail_envelope_count();
$sendNewsletter = call_action($client, $token, 'mgr/newsletter/send', array('id' => $secondId));
it_check(
    response_count($sendNewsletter, 'sent') >= 1,
    'mgr/newsletter/send queued and delivered the newsletter'
);
it_equals(
    $beforeNewsletterSend + response_count($sendNewsletter, 'sent'),
    it_mail_envelope_count(),
    'mgr/newsletter/send delivered through the SMTP sink'
);

call_action($client, $token, 'mgr/newsletter/subscriber/remove', array('ids' => $secondSubscriberId));
it_equals(
    0,
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_table('sendex_subscribers') . ' WHERE newsletter_id = ?',
        array($secondId)
    ),
    'mgr/newsletter/subscriber/remove deleted the subscriber'
);

call_action($client, $token, 'mgr/newsletter/remove', array('ids' => $secondId));
it_equals(
    0,
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_table('sendex_newsletters') . ' WHERE id = ?',
        array($secondId)
    ),
    'mgr/newsletter/remove deleted the newsletter'
);

exit(it_summary('connector-smoke'));
