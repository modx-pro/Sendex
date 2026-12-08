<?php

require_once dirname(__DIR__) . '/model/sendex/sxmodxconfigpath.class.php';
require_once dirname(__DIR__) . '/model/sendex/sxmodxboot.class.php';

if (!sxModxConfigPath::corePathDefined() || !defined('MODX_CONFIG_KEY')) {
    $env = getenv('MODX_CONFIG_CORE');
    $arg = (isset($argv) && isset($argv[1])) ? $argv[1] : null;
    $default = dirname(__FILE__, 5) . '/config.core.php';
    $modxConfigPath = sxModxConfigPath::resolveConfigCoreFile(
        $arg,
        $default,
        ($env !== false && $env !== '') ? $env : null
    );
    if ($modxConfigPath === null) {
        fwrite(
            STDERR,
            "Sendex cron: config.core.php not found.\n"
            . "Pass the path as the first argument, or set MODX_CONFIG_CORE.\n"
            . "Example: php cron/send.php /path/to/config.core.php\n"
        );
        exit(1);
    }
    require_once $modxConfigPath;
}

if (!defined('MODX_CONFIG_KEY')) {
    fwrite(STDERR, "Sendex cron: MODX_CONFIG_KEY is not defined after loading config.core.php\n");
    exit(1);
}

$configFile = MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "Sendex cron: MODX config not found: {$configFile}\n");
    exit(1);
}
require_once $configFile;

try {
    $modx = sxModxBoot::boot();
} catch (RuntimeException $e) {
    fwrite(STDERR, "Sendex cron: " . $e->getMessage() . "\n");
    exit(1);
}

$corePath = $modx->getOption('sendex_core_path', null, $modx->getOption('core_path') . 'components/sendex/');
require_once $corePath . 'bootstrap.php';
sendexBootstrap($modx);

sxQueueSender::flush($modx, array(
    'limit'     => $modx->getOption('sendex_queue_limit', null, 100, true),
    'logErrors' => true,
));
