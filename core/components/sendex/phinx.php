<?php

/**
 * Phinx configuration for Sendex (MODX Revolution 2 and 3).
 *
 * Uses MODX database settings. CLI: vendor/bin/phinx migrate -c phinx.php
 */

if (!class_exists('sxModxBoot', false)) {
    require_once __DIR__ . '/model/sendex/sxmodxboot.class.php';
}
require_once __DIR__ . '/model/sendex/sxphinxconfig.class.php';

// Reuse $modx when Phinx runs from the package resolver; boot it for CLI.
$modx = sxModxBoot::boot(
    isset($modx) ? $modx : null,
    array('default_config_core' => dirname(__FILE__, 4) . '/config.core.php')
);

$dbConfig = sxPhinxConfig::buildDbConfig($modx);
$migrationTable = sxPhinxConfig::migrationTableName($dbConfig['table_prefix']);

return array(
    'paths' => array(
        'migrations' => __DIR__ . '/migrations',
        'seeds' => __DIR__ . '/seeds',
    ),
    'environments' => array(
        'default_migration_table' => $migrationTable,
        'default_environment' => 'production',
        'production' => $dbConfig,
        'development' => $dbConfig,
    ),
    'version_order' => 'creation',
);
