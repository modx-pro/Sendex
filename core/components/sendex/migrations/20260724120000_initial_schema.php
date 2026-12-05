<?php

use Phinx\Migration\AbstractMigration;

/**
 * Create Sendex tables via xPDO Manager from model metadata.
 */
class InitialSchema extends AbstractMigration
{
    /** @var string[] */
    protected $modelClasses = array(
        'sxNewsletter',
        'sxSubscriber',
        'sxQueue',
    );

    public function up()
    {
        $modx = $this->bootModx();
        $modelPath = MODX_CORE_PATH . 'components/sendex/model/';
        $modx->addPackage('sendex', $modelPath);
        $manager = $modx->getManager();

        foreach ($this->modelClasses as $className) {
            $tableName = $modx->getTableName($className);
            $bare = trim($tableName, '`');

            $sql = "SHOW TABLES LIKE " . $this->adapter->getConnection()->quote($bare);
            $stmt = $this->adapter->getConnection()->query($sql);
            if ($stmt && $stmt->fetch()) {
                continue;
            }

            $manager->createObjectContainer($className);
        }
    }

    public function down()
    {
        // Keep data: do not drop tables on rollback.
    }

    /**
     * @return modX
     */
    protected function bootModx()
    {
        require_once dirname(__DIR__) . '/model/sendex/sxmodxconfigpath.class.php';

        if (!sxModxConfigPath::corePathDefined()) {
            $env = getenv('MODX_CONFIG_CORE');
            $modxConfigPath = sxModxConfigPath::resolveConfigCoreFile(
                null,
                dirname(__FILE__, 5) . '/config.core.php',
                ($env !== false && $env !== '') ? $env : null
            );
            if ($modxConfigPath === null) {
                throw new RuntimeException(
                    'MODX_CORE_PATH is not defined and config.core.php was not found'
                    . ' (set MODX_CONFIG_CORE or place config.core.php next to the web root)'
                );
            }
            require_once $modxConfigPath;
        }

        if (!sxModxConfigPath::corePathDefined()) {
            throw new RuntimeException('MODX_CORE_PATH not defined');
        }

        if (!class_exists('modX')) {
            require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
        }

        $modx = new modX();
        $modx->initialize('mgr');

        return $modx;
    }
}
