<?php

/**
 * Drop and recreate the integration database so every scenario starts from a clean MODX (#175).
 */

require_once __DIR__ . '/lib.php';

$name = (string) it_env('SENDEX_IT_DB_NAME', 'modx');
if (preg_match('/^[A-Za-z0-9_]+$/', $name) !== 1) {
    it_abort('Refusing to reset a database with an unsafe name: ' . $name);
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;charset=utf8mb4',
    it_env('SENDEX_IT_DB_HOST', '127.0.0.1'),
    it_env('SENDEX_IT_DB_PORT', '3306')
);

try {
    $pdo = new PDO(
        $dsn,
        it_env('SENDEX_IT_DB_USER', 'root'),
        it_env('SENDEX_IT_DB_PASS', 'root'),
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
    );
    $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
    $pdo->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} catch (Throwable $e) {
    it_abort('Cannot reset database ' . $name . ': ' . $e->getMessage());
}

echo 'Reset database ' . $name . PHP_EOL;
