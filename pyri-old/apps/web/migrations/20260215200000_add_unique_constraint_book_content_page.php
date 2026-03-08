<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Add UNIQUE constraint on book_content (book_id, content_type, page_number).
 *
 * The ON DUPLICATE KEY UPDATE in reading-interface---.php never triggers without
 * this constraint — every page save creates a duplicate row. This is critical
 * for the per-page incremental OCR pipeline (resume/reprocess would multiply rows).
 *
 * Before adding the constraint, deduplicate existing rows by keeping
 * the row with the highest id for each (book_id, content_type, page_number).
 */
final class AddUniqueConstraintBookContentPage extends AbstractMigration
{
    public function up(): void
    {
        // Only deduplicate rows that have a page_number (chapter rows have NULL page_number)
        $this->execute("
            DELETE bc1 FROM book_content bc1
            INNER JOIN book_content bc2
              ON bc1.book_id = bc2.book_id
              AND bc1.content_type = bc2.content_type
              AND bc1.page_number = bc2.page_number
              AND bc1.page_number IS NOT NULL
              AND bc1.id < bc2.id
        ");

        // Add UNIQUE constraint (only for rows with non-NULL page_number)
        // MySQL unique keys allow multiple NULLs, so chapter rows (page_number=NULL) are unaffected
        $this->execute("
            ALTER TABLE book_content
            ADD UNIQUE KEY uk_book_content_page (book_id, content_type, page_number)
        ");
    }

    public function down(): void
    {
        $this->execute("
            ALTER TABLE book_content
            DROP INDEX uk_book_content_page
        ");
    }
}
