<?php

require_once dirname(__DIR__) . '/model/sendex/sxmodxconfigpath.class.php';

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

require_once MODX_CORE_PATH . 'config/' . MODX_CONFIG_KEY . '.inc.php';
require_once MODX_CONNECTORS_PATH . 'index.php';

$corePath = $modx->getOption('sendex_core_path', null, $modx->getOption('core_path') . 'components/sendex/');
require_once $corePath . 'bootstrap.php';
sendexBootstrap($modx);

sxQueueSender::flush($modx, array(
    'limit'     => $modx->getOption('sendex_queue_limit', null, 100, true),
    'logErrors' => true,
));
