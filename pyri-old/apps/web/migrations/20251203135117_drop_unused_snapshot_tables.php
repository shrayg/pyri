<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropUnusedSnapshotTables extends AbstractMigration
{
    /**
     * Drop unused snapshot/backup tables
     *
     * These tables were created during development and testing phases but are
     * no longer actively used in the codebase. They have no foreign key
     * dependencies and no code references.
     *
     * Tables dropped:
     * - annotation_import_status_snapshot (import testing backup)
     * - books_snapshot, books_test_snapshot (book table backups)
     * - book_content_snapshot, book_content_test_snapshot (content backups)
     * - highlights_snapshot, highlights_test_snapshot (highlights backups)
     * - user_notes_snapshot, user_notes_test_snapshot (notes backups)
     * - book_27_* tables (feature 042 development backups)
     */
    public function up(): void
    {
        $tablesToDrop = [
            'annotation_import_status_snapshot',
            'books_snapshot',
            'books_test_snapshot',
            'book_content_snapshot',
            'book_content_test_snapshot',
            'highlights_snapshot',
            'highlights_test_snapshot',
            'user_notes_snapshot',
            'user_notes_test_snapshot',
            'book_27_snapshot_before_042',
            'book_27_snapshot_book',
            'book_27_snapshot_chapters',
            'book_27_chapters_before_042',
        ];

        foreach ($tablesToDrop as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }
    }

    /**
     * No down() method - these are disposable backup tables
     * that do not need to be restored
     */
    public function down(): void
    {
        // Snapshot tables are disposable and do not need restoration
        // If needed, they can be recreated from the source tables
    }
}
