<?php

/**
 * Shared helpers for the MODX integration scenarios (#175).
 *
 * The scripts in tests/Integration run against a real MODX install (2.8 / 3.x): they boot
 * modX, call the HTTP connector, assert against the live database and exit non-zero when a
 * check fails. Nothing in here is loaded by the PHPUnit suite, which stays stub based.
 */

/* ------------------------------------------------------------------ environment */

function it_env($key, $default = null)
{
    $value = getenv($key);

    return ($value === false || $value === '') ? $default : $value;
}

function it_repo_root()
{
    return dirname(__DIR__, 2);
}

function it_modx_dir()
{
    return rtrim((string) it_env('SENDEX_IT_MODX_DIR', it_repo_root() . '/modx'), '/');
}

function it_prefix()
{
    return (string) it_env('SENDEX_IT_PREFIX', 'modx_');
}

function it_table($bare)
{
    return it_prefix() . $bare;
}

/* ------------------------------------------------------------------ assertions */

function &it_state()
{
    if (!isset($GLOBALS['sendex_it_state'])) {
        $GLOBALS['sendex_it_state'] = array(
            'passed' => 0,
            'failed' => 0,
            'failures' => array(),
            'warnings' => array(),
        );
    }

    return $GLOBALS['sendex_it_state'];
}

function it_export($value)
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }
    if ($value === null) {
        return 'null';
    }
    if (is_scalar($value)) {
        return (string) $value;
    }

    $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return $encoded === false ? '[unencodable]' : $encoded;
}

function it_check($condition, $label, $detail = '')
{
    $state = &it_state();
    if ($condition) {
        $state['passed']++;
        echo '  ok   ' . $label . PHP_EOL;

        return true;
    }

    $state['failed']++;
    $message = $detail === '' ? $label : $label . ' -- ' . $detail;
    $state['failures'][] = $message;
    echo '  FAIL ' . $message . PHP_EOL;

    return false;
}

function it_equals($expected, $actual, $label)
{
    return it_check(
        $expected === $actual,
        $label,
        'expected ' . it_export($expected) . ', got ' . it_export($actual)
    );
}

function it_contains($needle, $haystack, $label)
{
    return it_check(
        is_string($haystack) && strpos($haystack, $needle) !== false,
        $label,
        'missing ' . it_export($needle)
    );
}

function it_warn($message)
{
    $state = &it_state();
    $state['warnings'][] = $message;
    echo '  warn ' . $message . PHP_EOL;
}

function it_abort($message)
{
    fwrite(STDERR, 'ABORT: ' . $message . PHP_EOL);
    exit(2);
}

function it_summary($title)
{
    $state = &it_state();
    echo PHP_EOL . $title . ': ' . $state['passed'] . ' passed, ' . $state['failed'] . ' failed';
    if ($state['warnings'] !== array()) {
        echo ', ' . count($state['warnings']) . ' warnings';
    }
    echo PHP_EOL;

    if ($state['failed'] > 0) {
        foreach ($state['failures'] as $failure) {
            echo '  - ' . $failure . PHP_EOL;
        }

        return 1;
    }

    return 0;
}

/* ------------------------------------------------------------------ database */

function it_pdo()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        it_env('SENDEX_IT_DB_HOST', '127.0.0.1'),
        it_env('SENDEX_IT_DB_PORT', '3306'),
        it_env('SENDEX_IT_DB_NAME', 'modx')
    );

    $pdo = new PDO(
        $dsn,
        it_env('SENDEX_IT_DB_USER', 'root'),
        it_env('SENDEX_IT_DB_PASS', 'root'),
        array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        )
    );

    return $pdo;
}

function it_query($sql, array $params = array())
{
    $statement = it_pdo()->prepare($sql);
    $statement->execute($params);

    return $statement;
}

function it_all($sql, array $params = array())
{
    return it_query($sql, $params)->fetchAll();
}

function it_one($sql, array $params = array())
{
    $row = it_query($sql, $params)->fetch();

    return $row === false ? null : $row;
}

function it_scalar($sql, array $params = array())
{
    $row = it_one($sql, $params);

    return $row === null ? null : reset($row);
}

function it_exec($sql, array $params = array())
{
    return it_query($sql, $params)->rowCount();
}

function it_table_exists($bare)
{
    $count = (int) it_scalar(
        'SELECT COUNT(*) FROM information_schema.tables'
        . ' WHERE table_schema = DATABASE() AND table_name = ?',
        array(it_table($bare))
    );

    return $count > 0;
}

function it_table_status($bare)
{
    return it_one(
        'SELECT ENGINE, TABLE_COLLATION FROM information_schema.tables'
        . ' WHERE table_schema = DATABASE() AND table_name = ?',
        array(it_table($bare))
    );
}

/**
 * @param string $bare Bare table name without the MODX prefix
 * @return array<string,array<string,mixed>> Column name => column definition
 */
function it_columns($bare)
{
    $columns = array();
    $rows = it_all(
        'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT,'
        . ' CHARACTER_SET_NAME, COLLATION_NAME, EXTRA'
        . ' FROM information_schema.columns'
        . ' WHERE table_schema = DATABASE() AND table_name = ?'
        . ' ORDER BY ORDINAL_POSITION',
        array(it_table($bare))
    );
    foreach ($rows as $row) {
        $columns[$row['COLUMN_NAME']] = $row;
    }

    return $columns;
}

/**
 * @param string $bare Bare table name without the MODX prefix
 * @return array<string,array{unique:bool,columns:string[]}> Index name => definition
 */
function it_indexes($bare)
{
    $indexes = array();
    $rows = it_all(
        'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE, SEQ_IN_INDEX'
        . ' FROM information_schema.statistics'
        . ' WHERE table_schema = DATABASE() AND table_name = ?'
        . ' ORDER BY INDEX_NAME, SEQ_IN_INDEX',
        array(it_table($bare))
    );
    foreach ($rows as $row) {
        $name = $row['INDEX_NAME'];
        if (!isset($indexes[$name])) {
            $indexes[$name] = array(
                'unique' => (int) $row['NON_UNIQUE'] === 0,
                'columns' => array(),
            );
        }
        $indexes[$name]['columns'][] = $row['COLUMN_NAME'];
    }

    return $indexes;
}

/* ------------------------------------------------------------------ MODX */

/**
 * Boot a modX instance for CLI scripts against the installed MODX.
 *
 * @return object modX instance (MODX 2) or MODX\Revolution\modX (MODX 3)
 */
function it_boot_modx()
{
    $configCore = it_modx_dir() . '/config.core.php';
    if (!is_file($configCore)) {
        it_abort('config.core.php not found at ' . $configCore);
    }

    require_once $configCore;

    $configKey = defined('MODX_CONFIG_KEY') ? MODX_CONFIG_KEY : 'config';
    $configFile = MODX_CORE_PATH . 'config/' . $configKey . '.inc.php';
    if (!is_file($configFile)) {
        it_abort('MODX config not found at ' . $configFile);
    }
    require_once $configFile;

    if (is_file(MODX_CORE_PATH . 'vendor/autoload.php')) {
        require_once MODX_CORE_PATH . 'vendor/autoload.php';
    }

    $modernClass = 'MODX\\Revolution\\modX';
    if (!class_exists('modX', false) && !class_exists($modernClass, false)) {
        $legacy = MODX_CORE_PATH . 'model/modx/modx.class.php';
        if (is_file($legacy)) {
            require_once $legacy;
        }
    }

    if (class_exists($modernClass)) {
        $modx = new $modernClass();
    } elseif (class_exists('modX')) {
        $modx = new modX();
    } else {
        it_abort('No MODX class found in ' . MODX_CORE_PATH);
    }
    $modx->initialize('mgr');

    // MODX replaces the PHP error handler during initialize(); keep recording deprecations.
    it_install_deprecation_handler();

    return $modx;
}

/**
 * Shared modX instance for the current script (MODX must not be booted twice per process).
 *
 * @return modX
 */
function it_modx()
{
    static $modx = null;
    if ($modx === null) {
        $modx = it_boot_modx();
    }

    return $modx;
}

/**
 * Resolve a MODX core table name through the model.
 *
 * MODX 2 and 3 name core tables differently (site_htmlsnippets vs chunks in older maps),
 * so integration SQL must never hardcode them.
 *
 * @param string $classKey e.g. modChunk
 * @return string Prefixed table name without backticks
 */
function it_core_table($classKey)
{
    $modx = it_modx();
    $candidates = array(
        $classKey,
        'transport.' . $classKey,
        'MODX\\Revolution\\Transport\\' . $classKey,
    );

    foreach ($candidates as $candidate) {
        $table = $modx->getTableName($candidate);
        $table = is_string($table) ? trim($table, '`') : '';
        if ($table !== '') {
            return $table;
        }
    }

    it_abort('Cannot resolve the table name of ' . $classKey);
}

/**
 * Load the installed Sendex component (model + bootstrap) into a modX instance.
 *
 * @param modX $modx
 * @return object Sendex service instance
 */
function it_boot_sendex($modx)
{
    $componentPath = MODX_CORE_PATH . 'components/sendex/';
    if (!is_file($componentPath . 'bootstrap.php')) {
        it_abort('Sendex is not installed at ' . $componentPath);
    }

    $modx->addPackage('sendex', $componentPath . 'model/');
    require_once $componentPath . 'bootstrap.php';

    return sendexBootstrap($modx);
}

/**
 * Wipe the MODX cache directory (settings, elements, logs) so the next request reloads them.
 */
function it_clear_cache()
{
    $cache = MODX_CORE_PATH . 'cache';
    if (!is_dir($cache)) {
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
            continue;
        }
        @unlink($item->getPathname());
    }
}

/**
 * @return array{id:int,username:string,email:string,blocked:int} The MODX admin account
 */
function it_admin_user()
{
    $username = (string) it_env('SENDEX_IT_ADMIN_USER', 'admin');
    $row = it_one(
        'SELECT u.id AS id, u.username AS username, a.email AS email, a.blocked AS blocked'
        . ' FROM ' . it_core_table('modUser') . ' AS u'
        . ' INNER JOIN ' . it_core_table('modUserProfile') . ' AS a ON a.internalKey = u.id'
        . ' WHERE u.username = ?',
        array($username)
    );

    if ($row === null) {
        it_abort('Admin user not found: ' . $username);
    }

    return array(
        'id' => (int) $row['id'],
        'username' => (string) $row['username'],
        'email' => (string) $row['email'],
        'blocked' => (int) $row['blocked'],
    );
}

/**
 * @param string $name
 * @return int Template id created by seed-baseline.php
 */
function it_template_id($name = 'Sendex IT Template')
{
    $id = it_scalar(
        'SELECT id FROM ' . it_core_table('modTemplate') . ' WHERE templatename = ?',
        array($name)
    );
    if ($id === null) {
        it_abort('Template not found: ' . $name . ' (run seed-baseline.php first)');
    }

    return (int) $id;
}

/**
 * @return string Directory the SMTP sink writes messages to
 */
function it_mail_dir()
{
    return rtrim((string) it_env('SENDEX_IT_MAIL_DIR', sys_get_temp_dir() . '/sendex-it-mail'), '/');
}

/**
 * Load or create the modTransportPackage row for a transport signature.
 *
 * @param modX $modx
 * @param string $signature e.g. sendex-2.0.2-pl
 * @return object modTransportPackage
 */
function it_transport_package($modx, $signature)
{
    $legacyKey = 'transport.modTransportPackage';
    $package = $modx->getObject($legacyKey, array('signature' => $signature));
    if (!is_object($package)) {
        $package = $modx->newObject($legacyKey);
    }
    if (!is_object($package)) {
        $class = 'MODX\\Revolution\\Transport\\modTransportPackage';
        if (!class_exists($class)) {
            it_abort('Cannot resolve the MODX transport package class');
        }
        $package = new $class($modx);
    }

    $parts = explode('-', $signature);
    $package->set('signature', $signature);
    $package->set('package_name', $parts[0]);
    $package->set('source', $signature . '.transport.zip');
    $package->set('workspace', 1);
    $package->set('provider', 0);
    // xPDOTransport::STATE_PACKED
    $package->set('state', 1);
    $package->setPackageVersionData();
    $package->save();

    return $package;
}

/**
 * @param modX $modx
 * @return int 2 or 3
 */
function it_modx_major($modx)
{
    $version = $modx->getVersionData();

    return (int) (isset($version['version']) ? $version['version'] : 2);
}

/**
 * Record PHP deprecations into SENDEX_IT_DEPRECATION_LOG (JSON lines).
 *
 * Installed as auto_prepend_file for every integration process and re-installed after
 * MODX took over the error handler, so both pre-boot and post-boot deprecations land in
 * the same file. The handler records the deprecation and also emits it to the PHP error
 * log, then returns true to avoid duplicate/default output. Sendex-owned deprecations
 * fail the job, MODX core ones are reported only.
 */
function it_install_deprecation_handler()
{
    $log = it_env('SENDEX_IT_DEPRECATION_LOG');
    if ($log === null) {
        return;
    }

    set_error_handler(static function ($errno, $errstr, $errfile = '', $errline = 0) use ($log) {
        if ($errno !== E_DEPRECATED && $errno !== E_USER_DEPRECATED) {
            return false;
        }

        $entry = array(
            'errno' => $errno,
            'message' => (string) $errstr,
            'file' => (string) $errfile,
            'line' => (int) $errline,
            'sapi' => PHP_SAPI,
        );
        @file_put_contents(
            $log,
            json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
            FILE_APPEND | LOCK_EX
        );
        @error_log('[Sendex IT deprecation] ' . $errstr . ' in ' . $errfile . ':' . $errline);

        return true;
    });
}

/**
 * True when a file path belongs to the Sendex component (installed or repository copy).
 *
 * @param string $path
 * @return bool
 */
function it_is_sendex_path($path)
{
    return (bool) preg_match('#/components/sendex/#', (string) $path);
}

/**
 * @return string[] MODX log files of the installed instance
 */
function it_modx_log_files()
{
    $files = array();
    $directories = array(
        it_modx_dir() . '/core/cache/logs',
        it_modx_dir() . '/core/logs',
    );

    foreach ($directories as $directory) {
        if (!is_dir($directory)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $item) {
            if ($item->isFile() && strpos($item->getFilename(), '.log') !== false) {
                $files[] = $item->getPathname();
            }
        }
    }

    sort($files);

    return $files;
}

/**
 * @return string[] Every line of every MODX log file
 */
function it_log_lines()
{
    $lines = array();
    foreach (it_modx_log_files() as $file) {
        $content = @file($file, FILE_IGNORE_NEW_LINES);
        if (!is_array($content)) {
            continue;
        }
        foreach ($content as $line) {
            $lines[] = $line;
        }
    }

    return $lines;
}

/**
 * @param string $needle
 * @return bool True when any MODX log line contains the needle
 */
function it_log_contains($needle)
{
    foreach (it_log_lines() as $line) {
        if (strpos($line, $needle) !== false) {
            return true;
        }
    }

    return false;
}
