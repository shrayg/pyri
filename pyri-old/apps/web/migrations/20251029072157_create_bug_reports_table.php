<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateBugReportsTable extends AbstractMigration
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
        $table = $this->table('bug_reports');
        $table->addColumn('name', 'string', ['limit' => 255])
              ->addColumn('short_summary', 'string', ['limit' => 500, 'null' => true])
              ->addColumn('full_description', 'text', ['null' => true])
              ->addColumn('metadata', 'json', ['null' => true])
              ->addColumn('screenshot_path', 'string', ['limit' => 500, 'null' => true])
              ->addColumn('url', 'string', ['limit' => 500, 'null' => true])
              ->addColumn('bug_status', 'enum', [
                  'values' => ['unchecked', 'unresolved', 'active', 'resolved'],
                  'default' => 'unchecked'
              ])
              ->addColumn('resolution_summary', 'text', ['null' => true])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['bug_status'])
              ->addIndex(['created_at'])
              ->create();
    }
}
