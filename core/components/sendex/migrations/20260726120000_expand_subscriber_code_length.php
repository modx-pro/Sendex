<?php

use Phinx\Migration\AbstractMigration;

/**
 * Expand subscriber code column for CSPRNG tokens (#132).
 */
class ExpandSubscriberCodeLength extends AbstractMigration
{
    public function up()
    {
        if (!$this->hasTable('sendex_subscribers')) {
            return;
        }

        $table = $this->quotedTableName('sendex_subscribers');
        $this->execute(
            'ALTER TABLE ' . $table
            . ' MODIFY code CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT \'\''
        );
    }

    public function down()
    {
        if (!$this->hasTable('sendex_subscribers')) {
            return;
        }

        $table = $this->quotedTableName('sendex_subscribers');
        $this->execute(
            'ALTER TABLE ' . $table
            . ' MODIFY code CHAR(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT \'\''
        );
    }

    /**
     * @param string $tableName
     * @return string
     */
    private function quotedTableName($tableName)
    {
        $adapter = $this->getAdapter();
        if (method_exists($adapter, 'getAdapterTableName')) {
            $tableName = $adapter->getAdapterTableName($tableName);
        } elseif ($adapter->hasOption('table_prefix')) {
            $tableName = (string) $adapter->getOption('table_prefix') . $tableName;
        }

        return $adapter->quoteTableName($tableName);
    }
}
