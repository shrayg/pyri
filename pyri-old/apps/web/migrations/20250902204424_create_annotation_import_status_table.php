<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateAnnotationImportStatusTable extends AbstractMigration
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
        $table = $this->table('annotation_import_status');
        
        $table->addColumn('user_id', 'integer', ['null' => false])
              ->addColumn('book_id', 'integer', ['null' => false])
              ->addColumn('file_name', 'string', ['limit' => 255, 'null' => true])
              ->addColumn('import_status', 'enum', [
                  'values' => ['pending', 'processing', 'completed', 'failed'],
                  'default' => 'pending',
                  'null' => false
              ])
              ->addColumn('total_annotations', 'integer', ['null' => true])
              ->addColumn('imported_count', 'integer', ['default' => 0])
              ->addColumn('unmatched_count', 'integer', ['default' => 0])
              ->addColumn('skipped_duplicates', 'integer', ['default' => 0])
              ->addColumn('error_message', 'text', ['null' => true])
              ->addColumn('started_at', 'timestamp', ['null' => true])
              ->addColumn('completed_at', 'timestamp', ['null' => true])
              ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', [
                  'default' => 'CURRENT_TIMESTAMP',
                  'update' => 'CURRENT_TIMESTAMP'
              ])
              ->addIndex(['user_id', 'book_id'], ['name' => 'idx_user_book'])
              ->addIndex(['import_status'], ['name' => 'idx_import_status'])
              ->addIndex(['updated_at'], ['name' => 'idx_import_updated'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
              ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE'])
              ->create();
    }
}
