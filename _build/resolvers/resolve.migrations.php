<?php

/**
 * Run Phinx migrations on package install/upgrade (shared hosting safe, no CLI).
 */

use Phinx\Config\Config;
use Phinx\Migration\Manager;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Reconnect if MySQL wait_timeout killed the PDO handle.
 *
 * @param modX $modx
 */
function sendexReconnectMigrations($modx)
{
    if ($modx->pdo === null) {
        $modx->connect();

        return;
    }

    try {
        $result = @$modx->pdo->query('SELECT 1');
        if ($result !== false) {
            return;
        }
    } catch (PDOException $e) {
        // Connection lost
    }

    $modx->log(modX::LOG_LEVEL_WARN, '[Sendex] DB connection lost, reconnecting...');
    $modx->pdo = null;
    if ($modx->connection) {
        $modx->connection->pdo = null;
    }
    $modx->connect();
}

/** @var xPDOTransport $object */
/** @var array $options */
/** @var modX $modx */

$success = true;

if ($object->xpdo) {
    $modx = $object->xpdo;

    switch ($options[xPDOTransport::PACKAGE_ACTION]) {
        case xPDOTransport::ACTION_INSTALL:
        case xPDOTransport::ACTION_UPGRADE:
            @ini_set('max_execution_time', '300');
            @ini_set('memory_limit', '256M');

            $componentPath = MODX_CORE_PATH . 'components/sendex/';
            $vendorAutoload = $componentPath . 'vendor/autoload.php';
            $phinxConfig = $componentPath . 'phinx.php';

            $schemaClassFile = $componentPath . 'model/sendex/sxqueueschema.class.php';
            if (file_exists($schemaClassFile)) {
                try {
                    if (!class_exists('sxQueueSchema', false)) {
                        require_once $schemaClassFile;
                    }
                    if (class_exists('sxQueueSchema', false) && method_exists('sxQueueSchema', 'clearCache')) {
                        sxQueueSchema::clearCache($modx);
                    }
                } catch (Throwable $e) {
                    $modx->log(
                        modX::LOG_LEVEL_WARN,
                        '[Sendex] Failed to clear queue schema cache: ' . $e->getMessage()
                    );
                }
            }

            if (!file_exists($vendorAutoload)) {
                $modx->log(
                    modX::LOG_LEVEL_ERROR,
                    '[Sendex] Phinx vendor/autoload.php not found at: ' . $vendorAutoload
                );
                $modx->log(
                    modX::LOG_LEVEL_ERROR,
                    '[Sendex] Run "composer install --no-dev" in: ' . $componentPath . ' before building the package.'
                );
                $modx->log(
                    modX::LOG_LEVEL_ERROR,
                    '[Sendex] Database migrations FAILED; package installation/upgrade is incomplete.'
                );
                $success = false;
                break;
            }

            if (!file_exists($phinxConfig)) {
                $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Phinx config not found at: ' . $phinxConfig);
                $modx->log(
                    modX::LOG_LEVEL_ERROR,
                    '[Sendex] Database migrations FAILED; package installation/upgrade is incomplete.'
                );
                $success = false;
                break;
            }

            sendexReconnectMigrations($modx);

            try {
                if (!class_exists('Phinx\\Config\\Config')) {
                    require_once $vendorAutoload;
                }

                $configArray = require $phinxConfig;
                if (!isset($configArray['paths']['migrations'])) {
                    $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Invalid Phinx config: missing migrations path');
                    $modx->log(
                        modX::LOG_LEVEL_ERROR,
                        '[Sendex] Database migrations FAILED; package installation/upgrade is incomplete.'
                    );
                    $success = false;
                    break;
                }

                $config = new Config($configArray);
                $input = new StringInput('');
                $output = new BufferedOutput();
                $manager = new Manager($config, $input, $output);

                $modx->log(modX::LOG_LEVEL_INFO, '[Sendex] Starting database migrations...');

                try {
                    $manager->migrate('production');
                } catch (Throwable $migrateEx) {
                    $modx->log(
                        modX::LOG_LEVEL_ERROR,
                        '[Sendex] Migration execution failed: ' . $migrateEx->getMessage()
                    );
                    throw $migrateEx;
                }

                $outputText = $output->fetch();
                if (!empty($outputText)) {
                    foreach (explode("\n", $outputText) as $line) {
                        if (trim($line) !== '') {
                            $modx->log(modX::LOG_LEVEL_INFO, '  ' . $line);
                        }
                    }
                }

                $modx->log(modX::LOG_LEVEL_INFO, '[Sendex] Database migrations completed');
            } catch (Throwable $e) {
                $success = false;
                $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Migration error: ' . $e->getMessage());
                $modx->log(modX::LOG_LEVEL_ERROR, '[Sendex] Stack trace: ' . $e->getTraceAsString());
                $modx->log(
                    modX::LOG_LEVEL_ERROR,
                    '[Sendex] Database migrations FAILED; package installation/upgrade is incomplete.'
                );
            }

            sendexReconnectMigrations($modx);

            if ($success && $options[xPDOTransport::PACKAGE_ACTION] === xPDOTransport::ACTION_UPGRADE) {
                $chunkUpgradeFile = $componentPath . 'model/sendex/sxstockchunkupgrade.class.php';
                if (file_exists($chunkUpgradeFile)) {
                    try {
                        require_once $chunkUpgradeFile;
                        sxStockChunkUpgrade::run($modx, $componentPath);
                    } catch (Throwable $e) {
                        $modx->log(
                            modX::LOG_LEVEL_ERROR,
                            '[Sendex] Stock chunk upgrade failed (#166): ' . $e->getMessage()
                        );
                    }
                }

                /** @var modSystemSetting $csrfSetting */
                $csrfSetting = $modx->getObject('modSystemSetting', array('key' => 'sendex_csrf_protect'));
                if ($csrfSetting) {
                    $value = $csrfSetting->get('value');
                    $enabled = in_array(strtolower(trim((string) $value)), array('1', 'true', 'yes', 'on'), true);
                    if (!$enabled) {
                        $csrfSetting->set('value', '1');
                        if ($csrfSetting->save()) {
                            $modx->cacheManager->refresh(array('system_settings' => array()));
                            $modx->log(
                                modX::LOG_LEVEL_WARN,
                                '[Sendex] Enabled sendex_csrf_protect for security (#129). '
                                . 'This check runs on every upgrade; if you intentionally disable CSRF protection, '
                                . 'set it back to 0 after each upgrade and ensure custom forms include sendex_csrf.'
                            );
                        } else {
                            $modx->log(
                                modX::LOG_LEVEL_ERROR,
                                '[Sendex] Failed to enable sendex_csrf_protect during upgrade (#129).'
                            );
                        }
                    }
                }
            }
            break;

        case xPDOTransport::ACTION_UNINSTALL:
            $modx->log(modX::LOG_LEVEL_INFO, '[Sendex] Database tables are preserved during uninstall');
            break;
    }
}

return $success;
