<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAnnotationImportFilesTable extends AbstractMigration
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
        $table = $this->table('annotation_import_files');
        
        $table->addColumn('import_id', 'integer', ['null' => false, 'signed' => false])
              ->addColumn('file_content', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG, 'null' => false])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['import_id'], ['name' => 'idx_import_id'])
              ->addForeignKey('import_id', 'annotation_import_status', 'id', ['delete' => 'CASCADE'])
              ->create();
    }
}
