<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPdfTextViewStatusToBooks extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('books');

        if (!$table->hasColumn('pdf_text_view_status')) {
            $table->addColumn('pdf_text_view_status', 'enum', [
                'values' => ['pending', 'processing', 'complete', 'failed'],
                'null' => true,
                'default' => null,
                'after' => 'format'
            ]);
        }

        $table->update();
    }

    public function down(): void
    {
        $table = $this->table('books');

        if ($table->hasColumn('pdf_text_view_status')) {
            $table->removeColumn('pdf_text_view_status');
        }

        $table->update();
    }
}
