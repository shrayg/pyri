<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Add correction_method column to book_content for tracking Level 2 OCR corrections.
 * Values: NULL (no correction), 'text' (Claude text fix), 'vision' (Claude Vision re-OCR).
 */
final class AddCorrectionMethodToBookContent extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('book_content');

        if (!$table->hasColumn('correction_method')) {
            $table->addColumn('correction_method', 'string', [
                'limit' => 20,
                'null' => true,
                'default' => null,
                'after' => 'word_count',
                'comment' => 'Level 2 correction: null, text, or vision',
            ]);
        }

        $table->update();
    }

    public function down(): void
    {
        $table = $this->table('book_content');

        if ($table->hasColumn('correction_method')) {
            $table->removeColumn('correction_method');
        }

        $table->update();
    }
}
