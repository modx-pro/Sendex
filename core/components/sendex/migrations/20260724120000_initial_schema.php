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
     * @return object
     */
    protected function bootModx()
    {
        if (!class_exists('sxModxBoot', false)) {
            require_once dirname(__DIR__) . '/model/sendex/sxmodxboot.class.php';
        }

        return sxModxBoot::boot(null, array(
            'default_config_core' => dirname(__FILE__, 5) . '/config.core.php',
        ));
    }
}
