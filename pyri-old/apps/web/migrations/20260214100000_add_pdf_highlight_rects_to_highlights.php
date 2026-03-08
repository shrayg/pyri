<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddPdfHighlightRectsToHighlights extends AbstractMigration
{
    public function up(): void
    {
        $table = $this->table('highlights');

        // Allow chapter_number to be NULL (PDF highlights don't have chapters)
        $table->changeColumn('chapter_number', 'integer', ['null' => true, 'default' => null]);

        // Add pdf_highlight_rects JSON column for storing PDF coordinate rectangles
        if (!$table->hasColumn('pdf_highlight_rects')) {
            $table->addColumn('pdf_highlight_rects', 'json', [
                'null' => true,
                'default' => null,
                'after' => 'highlight_color'
            ]);
        }

        $table->update();
    }

    public function down(): void
    {
        $table = $this->table('highlights');

        if ($table->hasColumn('pdf_highlight_rects')) {
            $table->removeColumn('pdf_highlight_rects');
        }

        $table->changeColumn('chapter_number', 'integer', ['null' => false]);
        $table->update();
    }
}
