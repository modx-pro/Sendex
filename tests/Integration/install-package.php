<?php

/**
 * Install (or upgrade to) a Sendex transport zip through the MODX package API (#175).
 *
 * Usage: php install-package.php <path/to/sendex-x.y.z-pl.transport.zip>
 */

require_once __DIR__ . '/lib.php';

$zip = isset($argv[1]) ? (string) $argv[1] : '';
if ($zip === '' || !is_file($zip)) {
    it_abort('usage: php install-package.php <transport.zip>');
}

$signature = basename($zip, '.transport.zip');
$modx = it_modx();
$modx->getService('error', 'error.modError');

$packageDir = MODX_CORE_PATH . 'packages/';
if (!is_dir($packageDir) && !mkdir($packageDir, 0777, true) && !is_dir($packageDir)) {
    it_abort('Cannot create ' . $packageDir);
}

$target = $packageDir . $signature . '.transport.zip';
if (realpath($zip) !== realpath($target) && !copy($zip, $target)) {
    it_abort('Cannot copy ' . $zip . ' to ' . $target);
}

$package = it_transport_package($modx, $signature);
$action = $package->previousVersionInstalled() ? 'upgrade' : 'install';
$installed = $package->install();

it_check($installed === true, 'transport package ' . $signature . ' installed as ' . $action);

$row = it_one(
    'SELECT signature, package_name, installed FROM ' . it_core_table('modTransportPackage')
    . ' WHERE signature = ?',
    array($signature)
);
it_check(
    $row !== null && $row['installed'] !== null,
    'package row for ' . $signature . ' is marked as installed'
);

it_clear_cache();

exit(it_summary('install-package (' . $action . ')'));
