<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddWritingProjectVersionsTable extends AbstractMigration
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
        $table = $this->table('writing_project_versions');
        
        $table->addColumn('project_id', 'integer', ['null' => false])
              ->addColumn('user_id', 'integer', ['null' => false])
              ->addColumn('version_number', 'integer', ['null' => false])
              ->addColumn('title', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('content', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG, 'null' => true])
              ->addColumn('content_plain', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG, 'null' => true])
              ->addColumn('word_count', 'integer', ['default' => 0])
              ->addColumn('character_count', 'integer', ['default' => 0])
              ->addColumn('version_type', 'enum', [
                  'values' => ['auto', 'manual', 'milestone', 'daily', 'pre_operation'],
                  'default' => 'auto'
              ])
              ->addColumn('trigger_reason', 'string', ['limit' => 100, 'null' => true])
              ->addColumn('version_comment', 'string', ['limit' => 500, 'null' => true])
              ->addColumn('metadata', 'json', ['null' => true])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
              
              // Add indexes for performance
              ->addIndex(['project_id'])
              ->addIndex(['user_id'])
              ->addIndex(['project_id', 'created_at'])
              ->addIndex(['project_id', 'version_number'])
              ->addIndex(['version_type'])
              
              // Add foreign key constraints
              ->addForeignKey('project_id', 'writing_projects', 'id', ['delete' => 'CASCADE'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
              
              ->create();
    }
}
