<?php

use Phinx\Migration\AbstractMigration;

/**
 * Queue claim owner token for safe release/drop (#221).
 */
class AddQueueClaimToken extends AbstractMigration
{
    public function up()
    {
        if (!$this->hasTable('sendex_queue')) {
            return;
        }

        $table = $this->table('sendex_queue');
        if (!$table->hasColumn('claimed_by')) {
            $table->addColumn('claimed_by', 'string', array(
                'limit' => 36,
                'null' => true,
                'default' => '',
                'after' => 'claimed_at',
            ));
            $table->update();
        }
    }

    public function down()
    {
        if (!$this->hasTable('sendex_queue')) {
            return;
        }

        $table = $this->table('sendex_queue');
        if ($table->hasColumn('claimed_by')) {
            $table->removeColumn('claimed_by');
            $table->update();
        }
    }
}
