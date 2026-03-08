<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddSourceTypeToAnnotationImportFiles extends AbstractMigration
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
        
        // Add source_type column to track the origin of imported annotations
        $table->addColumn('source_type', 'enum', [
            'values' => ['google_play_books', 'kindle_notebook', 'readwise', 'other'],
            'default' => 'google_play_books',
            'null' => false,
            'after' => 'import_id',
            'comment' => 'The source platform of the imported annotations'
        ]);
        
        $table->update();
    }
}