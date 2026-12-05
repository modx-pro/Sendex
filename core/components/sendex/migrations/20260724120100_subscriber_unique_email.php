<?php

use Phinx\Migration\AbstractMigration;

require_once dirname(__DIR__) . '/model/sendex/sxsubscriberuniquecollapse.class.php';

/**
 * Unique subscriber key: (newsletter_id, email) — one address per newsletter (#54 / #167).
 *
 * Collapse duplicate emails before ADD UNIQUE so 1.x guest+user pairs do not break migrate.
 */
class SubscriberUniqueEmail extends AbstractMigration
{
    public function up()
    {
        $table = $this->table('sendex_subscribers');

        if ($table->hasIndexByName('key')) {
            $table->removeIndexByName('key')->update();
        }

        $this->collapseDuplicateSubscriberEmails();

        if (!$table->hasIndexByName('key')) {
            $table
                ->addIndex(
                    array('newsletter_id', 'email'),
                    array(
                        'unique' => true,
                        'name' => 'key',
                    )
                )
                ->update();
        }
    }

    public function down()
    {
        $table = $this->table('sendex_subscribers');

        if ($table->hasIndexByName('key')) {
            $table->removeIndexByName('key')->update();
        }

        if (!$table->hasIndexByName('key')) {
            $table
                ->addIndex(
                    array('newsletter_id', 'user_id', 'email'),
                    array(
                        'unique' => true,
                        'name' => 'key',
                    )
                )
                ->update();
        }
    }

    /**
     * Keep user_id > 0 (else MIN id); remap queue.subscriber_id; delete losers (#167).
     */
    protected function collapseDuplicateSubscriberEmails()
    {
        if (!$this->hasTable('sendex_subscribers')) {
            return;
        }

        $subscribers = $this->quotedTableName('sendex_subscribers');
        $rows = $this->fetchAll(
            'SELECT id, newsletter_id, user_id, email FROM ' . $subscribers
        );
        if (!is_array($rows) || $rows === array()) {
            return;
        }

        $plan = sxSubscriberUniqueCollapse::plan($rows);
        if ($plan['remap'] === array()) {
            return;
        }

        if ($this->hasTable('sendex_queue')) {
            $queue = $this->quotedTableName('sendex_queue');
            foreach ($plan['remap'] as $deleteId => $keepId) {
                $this->execute(
                    'UPDATE ' . $queue
                    . ' SET subscriber_id = ' . (int) $keepId
                    . ' WHERE subscriber_id = ' . (int) $deleteId
                );
            }
        }

        $deleteIds = array_map('intval', $plan['delete']);
        if ($deleteIds === array()) {
            return;
        }

        $this->execute(
            'DELETE FROM ' . $subscribers
            . ' WHERE id IN (' . implode(',', $deleteIds) . ')'
        );
    }

    /**
     * @param string $tableName Bare name without MODX prefix
     * @return string Quoted physical table name (with prefix)
     */
    protected function quotedTableName($tableName)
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
