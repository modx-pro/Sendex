<?php

/**
 * Assert the installed Sendex schema, migrations, elements and settings (#175).
 *
 * Usage: php assert-schema.php [--mode=fresh|upgrade]
 *
 * fresh   - every column must match the model exactly (fresh install).
 * upgrade - same contract, but varchar widths of columns no migration owns may stay at the
 *           legacy 255 (1.1.x) value; the drift is reported as a warning.
 */

require_once __DIR__ . '/lib.php';

$mode = 'fresh';
foreach ($argv as $argument) {
    if (strpos($argument, '--mode=') === 0) {
        $mode = substr($argument, strlen('--mode='));
    }
}
if ($mode !== 'fresh' && $mode !== 'upgrade') {
    it_abort('Unknown --mode: ' . $mode);
}

/**
 * @param string $columnType information_schema COLUMN_TYPE
 * @return string
 */
function it_type_family($columnType)
{
    return preg_match('/^([a-z]+)/', (string) $columnType, $matches) === 1 ? $matches[1] : '';
}

/**
 * @param string $columnType
 * @return int|null Declared length for char/varchar columns
 */
function it_type_length($columnType)
{
    return preg_match('/^(?:var)?char\((\d+)\)/', (string) $columnType, $matches) === 1
        ? (int) $matches[1]
        : null;
}

/**
 * @param string $bare
 * @param array<string,array<string,mixed>> $expected
 * @param string $mode
 * @return void
 */
function it_assert_columns($bare, array $expected, $mode)
{
    if (!it_check(it_table_exists($bare), 'table ' . it_table($bare) . ' exists')) {
        return;
    }

    $columns = it_columns($bare);
    $expectedNames = array_merge(array('id'), array_keys($expected));
    $actualNames = array_keys($columns);
    sort($expectedNames);
    sort($actualNames);
    it_equals($expectedNames, $actualNames, 'column set of ' . it_table($bare));

    foreach ($expected as $name => $rules) {
        if (!isset($columns[$name])) {
            it_check(false, 'column ' . it_table($bare) . '.' . $name . ' exists');

            continue;
        }

        $column = $columns[$name];
        $columnType = (string) $column['COLUMN_TYPE'];

        if (isset($rules['type'])) {
            $expectedType = $rules['type'];
            $actualType = it_type_family($columnType);
            $ok = is_array($expectedType)
                ? in_array($actualType, $expectedType, true)
                : $expectedType === $actualType;
            it_check(
                $ok,
                it_table($bare) . '.' . $name . ' type',
                'expected ' . it_export($expectedType) . ', got ' . it_export($actualType)
            );
        }
        if (isset($rules['null'])) {
            it_equals($rules['null'], $column['IS_NULLABLE'], it_table($bare) . '.' . $name . ' nullability');
        }
        if (isset($rules['unsigned'])) {
            it_equals(
                $rules['unsigned'],
                strpos($columnType, 'unsigned') !== false,
                it_table($bare) . '.' . $name . ' unsigned'
            );
        }
        if (isset($rules['collation'])) {
            it_equals(
                $rules['collation'],
                (string) $column['COLLATION_NAME'],
                it_table($bare) . '.' . $name . ' collation'
            );
        }
        if (isset($rules['length'])) {
            $length = it_type_length($columnType);
            if ($mode === 'upgrade' && !empty($rules['width_tolerant'])) {
                it_check(
                    $length !== null && $length >= $rules['length'] && $length <= 255,
                    it_table($bare) . '.' . $name . ' varchar width is 191..255',
                    'got ' . it_export($length)
                );
                if ($length !== $rules['length']) {
                    it_warn(
                        it_table($bare) . '.' . $name . ' is varchar(' . $length . ') instead of '
                        . $rules['length'] . ': legacy width kept by the upgrade path'
                    );
                }
                continue;
            }
            it_equals($rules['length'], $length, it_table($bare) . '.' . $name . ' length');
        }
    }
}

/**
 * @param string $bare
 * @param array<string,array{unique:bool,columns:string[]}> $expected
 * @return void
 */
function it_assert_indexes($bare, array $expected)
{
    if (!it_table_exists($bare)) {
        return;
    }

    $indexes = it_indexes($bare);
    foreach ($expected as $name => $rules) {
        if (!isset($indexes[$name])) {
            it_check(false, 'index ' . it_table($bare) . '.' . $name . ' exists');

            continue;
        }
        it_equals($rules['unique'], $indexes[$name]['unique'], 'index ' . it_table($bare) . '.' . $name . ' uniqueness');
        it_equals($rules['columns'], $indexes[$name]['columns'], 'index ' . it_table($bare) . '.' . $name . ' columns');
    }

    $expectedNames = array_keys($expected);
    $actualNames = array_keys($indexes);
    sort($expectedNames);
    sort($actualNames);
    it_equals($expectedNames, $actualNames, 'index set of ' . it_table($bare));
}

/**
 * @return string Package signature the scenario installed
 */
function it_package_signature()
{
    $signature = it_env('SENDEX_IT_PACKAGE_SIGNATURE');
    if ($signature !== null) {
        return $signature;
    }

    $config = (string) file_get_contents(it_repo_root() . '/_build/build.config.php');
    $version = preg_match("/define\('PKG_VERSION', '([^']+)'\)/", $config, $matches) === 1
        ? $matches[1]
        : '';
    $release = preg_match("/define\('PKG_RELEASE', '([^']+)'\)/", $config, $matches) === 1
        ? $matches[1]
        : 'pl';

    return 'sendex-' . $version . '-' . $release;
}

/* ------------------------------------------------------------------ tables */

$expectedColumns = array(
    'sendex_newsletters' => array(
        'name' => array('type' => 'varchar', 'length' => 100, 'null' => 'NO'),
        'description' => array('type' => array('text', 'mediumtext'), 'null' => 'YES'),
        'active' => array('type' => 'tinyint', 'unsigned' => true, 'null' => 'YES'),
        'template' => array('type' => 'int', 'unsigned' => true, 'null' => 'YES'),
        'image' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_subject' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_from' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_from_name' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_reply' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
    ),
    'sendex_subscribers' => array(
        'newsletter_id' => array('type' => 'int', 'unsigned' => true, 'null' => 'NO'),
        'user_id' => array('type' => 'int', 'unsigned' => true, 'null' => 'YES'),
        'email' => array(
            'type' => 'varchar',
            'length' => 191,
            'null' => 'YES',
            'collation' => 'utf8mb4_unicode_ci',
        ),
        'code' => array(
            'type' => 'char',
            'length' => 64,
            'null' => 'YES',
            'collation' => 'utf8mb4_unicode_ci',
        ),
    ),
    'sendex_queue' => array(
        'newsletter_id' => array('type' => 'int', 'unsigned' => true, 'null' => 'NO'),
        'subscriber_id' => array('type' => 'int', 'unsigned' => true, 'null' => 'NO'),
        'timestamp' => array('type' => 'timestamp', 'null' => 'NO'),
        'claimed_at' => array('type' => 'timestamp', 'null' => 'YES'),
        'claimed_by' => array('type' => 'varchar', 'length' => 36, 'null' => 'YES'),
        'attempts' => array('type' => 'int', 'unsigned' => true, 'null' => 'NO'),
        'expires_at' => array('type' => 'timestamp', 'null' => 'YES'),
        'email_to' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_subject' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_body' => array('type' => array('text', 'mediumtext'), 'null' => 'YES'),
        'email_from' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_from_name' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'email_reply' => array('type' => 'varchar', 'length' => 191, 'null' => 'YES', 'width_tolerant' => true),
        'hash' => array('type' => 'char', 'length' => 40, 'null' => 'YES'),
    ),
);

foreach ($expectedColumns as $bare => $rules) {
    it_assert_columns($bare, $rules, $mode);

    $status = it_table_status($bare);
    if ($status === null) {
        continue;
    }
    it_equals('INNODB', strtoupper((string) $status['ENGINE']), it_table($bare) . ' engine');
    it_equals(
        'utf8mb4_unicode_ci',
        (string) $status['TABLE_COLLATION'],
        it_table($bare) . ' table collation'
    );
}

$expectedIndexes = array(
    'sendex_newsletters' => array(
        'PRIMARY' => array('unique' => true, 'columns' => array('id')),
        'name' => array('unique' => false, 'columns' => array('name')),
        'active' => array('unique' => false, 'columns' => array('active')),
    ),
    'sendex_subscribers' => array(
        'PRIMARY' => array('unique' => true, 'columns' => array('id')),
        'key' => array('unique' => true, 'columns' => array('newsletter_id', 'email')),
        'code' => array('unique' => true, 'columns' => array('code')),
        'user_id' => array('unique' => false, 'columns' => array('user_id')),
    ),
    'sendex_queue' => array(
        'PRIMARY' => array('unique' => true, 'columns' => array('id')),
        'newsletter_id' => array('unique' => false, 'columns' => array('newsletter_id')),
        'subscriber_id' => array('unique' => false, 'columns' => array('subscriber_id')),
        'timestamp' => array('unique' => false, 'columns' => array('timestamp')),
        'hash' => array('unique' => true, 'columns' => array('hash')),
    ),
);

foreach ($expectedIndexes as $bare => $rules) {
    it_assert_indexes($bare, $rules);
}

/* ------------------------------------------------------------------ migrations */

$expectedVersions = array();
foreach (glob(it_repo_root() . '/core/components/sendex/migrations/*.php') as $file) {
    // Phinx stores the numeric version prefix of the file name, not the whole file name.
    if (preg_match('/^(\d+)/', basename($file, '.php'), $matches) === 1) {
        $expectedVersions[] = $matches[1];
    }
}
sort($expectedVersions);

if (it_check(it_table_exists('sendex_migrations'), 'table ' . it_table('sendex_migrations') . ' exists')) {
    $rows = it_all(
        'SELECT version, migration_name, end_time FROM ' . it_table('sendex_migrations')
        . ' ORDER BY version'
    );
    $actualVersions = array();
    foreach ($rows as $row) {
        $actualVersions[] = (string) $row['version'];
        it_check(
            $row['end_time'] !== null,
            'migration ' . $row['version'] . ' finished',
            'end_time is null'
        );
    }
    it_equals($expectedVersions, $actualVersions, 'applied migrations match the repository');
}

/* ------------------------------------------------------------------ elements */

it_check(
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_core_table('modNamespace') . ' WHERE name = ?',
        array('sendex')
    ) > 0,
    'sendex namespace is registered'
);

it_check(
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_core_table('modSnippet') . ' WHERE name = ?',
        array('Sendex')
    ) > 0,
    'Sendex snippet is installed'
);

it_check(
    (int) it_scalar(
        'SELECT COUNT(*) FROM ' . it_core_table('modPlugin') . ' WHERE name = ?',
        array('Sendex')
    ) > 0,
    'Sendex plugin is installed'
);

$modxMajor = it_modx_major(it_modx());
$menu = it_one(
    'SELECT action, permissions' . ($modxMajor >= 3 ? ', namespace' : '')
    . ' FROM ' . it_core_table('modMenu') . ' WHERE text = ?',
    array('sendex')
);
if (it_check($menu !== null, 'sendex manager menu is installed')) {
    it_equals('sendex_view', (string) $menu['permissions'], 'sendex menu permission');
    if ($modxMajor >= 3) {
        it_equals('index', (string) $menu['action'], 'sendex menu action (MODX 3)');
        it_equals('sendex', (string) $menu['namespace'], 'sendex menu namespace (MODX 3)');
    } else {
        $menuAction = it_one(
            'SELECT namespace, controller FROM ' . it_core_table('modAction') . ' WHERE id = ?',
            array((int) $menu['action'])
        );
        if (it_check($menuAction !== null, 'sendex menu action exists (MODX 2)')) {
            it_equals('sendex', (string) $menuAction['namespace'], 'sendex action namespace (MODX 2)');
            it_equals('index', (string) $menuAction['controller'], 'sendex action controller (MODX 2)');
        }
    }
}

/* ------------------------------------------------------------------ access policy */

$accessClass = function ($legacy) use ($modxMajor) {
    return $modxMajor >= 3 ? 'MODX\\Revolution\\' . $legacy : $legacy;
};
$sendexPermissions = array('sendex_view', 'sendex_manage', 'sendex_send', 'sendex_export');

$policyTemplateId = (int) it_scalar(
    'SELECT id FROM ' . it_core_table($accessClass('modAccessPolicyTemplate')) . ' WHERE name = ?',
    array('SendexPolicyTemplate')
);
if (it_check($policyTemplateId > 0, 'Sendex access policy template is installed')) {
    foreach ($sendexPermissions as $permission) {
        it_check(
            (int) it_scalar(
                'SELECT COUNT(*) FROM ' . it_core_table($accessClass('modAccessPermission'))
                . ' WHERE template = ? AND name = ?',
                array($policyTemplateId, $permission)
            ) > 0,
            'Sendex permission ' . $permission . ' is installed'
        );
    }
}

$sendexPolicy = it_one(
    'SELECT template FROM ' . it_core_table($accessClass('modAccessPolicy')) . ' WHERE name = ?',
    array('SendexPolicy')
);
if (it_check($sendexPolicy !== null, 'Sendex access policy is installed')) {
    it_equals($policyTemplateId, (int) $sendexPolicy['template'], 'Sendex policy uses the Sendex template');
}

$administratorPolicy = it_one(
    'SELECT data FROM ' . it_core_table($accessClass('modAccessPolicy')) . ' WHERE name = ?',
    array('Administrator')
);
if (it_check($administratorPolicy !== null, 'Administrator access policy exists')) {
    $administratorData = json_decode((string) $administratorPolicy['data'], true);
    $administratorData = is_array($administratorData) ? $administratorData : array();
    foreach ($sendexPermissions as $permission) {
        it_check(
            !empty($administratorData[$permission]),
            'Administrator policy has ' . $permission
        );
    }
}

$chunks = array(
    'tpl.Sendex.subscribe.auth',
    'tpl.Sendex.subscribe.guest',
    'tpl.Sendex.unsubscribe',
    'tpl.Sendex.confirm',
    'tpl.Sendex.activate',
);
foreach ($chunks as $chunk) {
    $content = it_scalar(
        'SELECT snippet FROM ' . it_core_table('modChunk') . ' WHERE name = ?',
        array($chunk)
    );
    if (!it_check(is_string($content) && $content !== '', 'chunk ' . $chunk . ' is installed')) {
        continue;
    }
    if ($chunk === 'tpl.Sendex.activate') {
        continue;
    }
    $hasCsrf = strpos((string) $content, 'sendex_csrf') !== false;
    if ($mode === 'fresh') {
        it_check($hasCsrf, 'chunk ' . $chunk . ' carries the CSRF field');

        continue;
    }
    // Upgrades may legitimately keep a customized stock chunk untouched (#166).
    if ($hasCsrf) {
        it_check(true, 'chunk ' . $chunk . ' carries the CSRF field');
    } else {
        it_warn('chunk ' . $chunk . ' has no CSRF field after upgrade (customized stock chunk?)');
    }
}

/* ------------------------------------------------------------------ settings */

$csrf = it_scalar(
    'SELECT value FROM ' . it_core_table('modSystemSetting') . ' WHERE `key` = ?',
    array('sendex_csrf_protect')
);
it_check(
    is_string($csrf) && in_array(strtolower(trim($csrf)), array('1', 'true', 'yes', 'on'), true),
    'sendex_csrf_protect is enabled',
    'got ' . it_export($csrf)
);

foreach (array('sendex_queue_limit', 'sendex_unsubscribe_page') as $key) {
    $value = it_scalar(
        'SELECT value FROM ' . it_core_table('modSystemSetting') . ' WHERE `key` = ?',
        array($key)
    );
    it_check($value !== null, $key . ' is installed');
}

$signature = it_package_signature();
$package = it_one(
    'SELECT signature, installed FROM ' . it_core_table('modTransportPackage')
    . ' WHERE signature = ?',
    array($signature)
);
it_check(
    $package !== null && $package['installed'] !== null,
    'package ' . $signature . ' is recorded as installed'
);

exit(it_summary('assert-schema (' . $mode . ')'));
