<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateJobHealthStatusTable extends AbstractMigration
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
        $table = $this->table('job_health_status');
        $table->addColumn('script_name', 'string', ['limit' => 255])
              ->addColumn('script_path', 'string', ['limit' => 500])
              ->addColumn('description', 'text', ['null' => true])
              ->addColumn('last_run_at', 'datetime', ['null' => true])
              ->addColumn('status', 'enum', ['values' => ['success', 'failed', 'partial', 'running'], 'default' => 'success'])
              ->addColumn('error_message', 'text', ['null' => true])
              ->addColumn('execution_time', 'integer', ['null' => true, 'comment' => 'Execution time in seconds'])
              ->addColumn('output', 'text', ['null' => true])
              ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['script_name'], ['unique' => true])
              ->addIndex(['status'])
              ->addIndex(['last_run_at'])
              ->create();
    }
}
