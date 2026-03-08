<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateJobQueueTable extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function change(): void
    {
        $table = $this->table('job_queue_jobs', [
            'id' => true,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'collation' => 'utf8mb4_unicode_ci'
        ]);
        
        $table->addColumn('pipeline', 'string', ['limit' => 500, 'null' => false])
              ->addColumn('payload', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG, 'null' => false, 'comment' => 'JSON payload data'])
              ->addColumn('added_dt', 'datetime', ['null' => false, 'comment' => 'In UTC'])
              ->addColumn('send_dt', 'datetime', ['null' => false, 'comment' => 'In UTC'])
              ->addColumn('priority', 'integer', ['signed' => true, 'null' => false, 'default' => 0])
              ->addColumn('is_reserved', 'boolean', ['null' => false, 'default' => 0])
              ->addColumn('reserved_dt', 'datetime', ['null' => true, 'comment' => 'In UTC'])
              ->addColumn('is_buried', 'boolean', ['null' => false, 'default' => 0])
              ->addColumn('buried_dt', 'datetime', ['null' => true, 'comment' => 'In UTC'])
              ->addColumn('attempts', 'integer', ['limit' => 4, 'signed' => false, 'null' => false, 'default' => 0])
              ->addColumn('time_to_retry_dt', 'datetime', ['null' => true])
              ->addIndex(['pipeline', 'send_dt', 'is_buried', 'is_reserved'], ['name' => 'pipeline_send_dt_is_buried_is_reserved'])
              ->create();
    }
}
