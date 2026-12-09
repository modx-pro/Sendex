<?php

if (!defined('PKG_NAME')) {
    require_once __DIR__ . '/build.config.php';
}

/* define sources */
$root = dirname(dirname(__FILE__)) . '/';
$sources = array(
    'root'        => $root,
    'build'       => $root . '_build/',
    'source_core' => $root . 'core/components/' . PKG_NAME_LOWER,
    'model'       => $root . 'core/components/' . PKG_NAME_LOWER . '/model/',
    'schema'      => $root . 'core/components/' . PKG_NAME_LOWER . '/model/schema/',
    'xml'         => $root . 'core/components/' . PKG_NAME_LOWER
        . '/model/schema/' . PKG_NAME_LOWER . '.mysql.schema.xml',
);
unset($root);

require_once $sources['source_core'] . '/model/sendex/sxmodxboot.class.php';
require_once $sources['build'] . '/includes/functions.php';

$modx = sxModxBoot::boot();
$modx->getService('error', 'error.modError');
$modx->setLogLevel(modX::LOG_LEVEL_INFO);
$modx->setLogTarget(XPDO_CLI_MODE ? 'ECHO' : 'HTML');

if (!sendexPrepareModelForBuild($modx, $sources['model'] . PKG_NAME_LOWER)) {
    $modx->log(
        modX::LOG_LEVEL_WARN,
        'Model regeneration skipped on MODX 3 (xPDO generator rewrites sx* maps to sendex\\sx*).'
    );
    exit(0);
}

$modx->loadClass('transport.modPackageBuilder', '', false, true);

/** @var xPDOManager $manager */
$manager = $modx->getManager();
/** @var xPDOGenerator $generator */
$generator = $manager->getGenerator();

// Remove old model
rrmdir($sources['model'] . PKG_NAME_LOWER . '/mysql');

// Generate a new one
$generator->parseSchema($sources['xml'], $sources['model']);
sendexNormalizeGeneratedPhpFiles($sources['model'] . PKG_NAME_LOWER);

$modx->log(modX::LOG_LEVEL_INFO, 'Model generated.');
