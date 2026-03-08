<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class OptimizeBookDetailIndexes extends AbstractMigration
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
    public function up(): void
    {
        // Add indexes for efficient book detail queries
        try {
            $this->execute("CREATE INDEX idx_user_reading_progress_book_user ON user_reading_progress(book_id, user_id)");
        } catch (Exception $e) {
            // Index may already exist, continue
        }
        
        try {
            $this->execute("CREATE INDEX idx_user_notes_book_user_recent ON user_notes(book_id, user_id, created_at DESC)");
        } catch (Exception $e) {
            // Index may already exist, continue
        }
        
        try {
            $this->execute("CREATE INDEX idx_books_genre_upload_date ON books(genre_id, upload_date DESC)");
        } catch (Exception $e) {
            // Index may already exist, continue
        }
        
        try {
            $this->execute("CREATE INDEX idx_user_book_access_user_book ON user_book_access(user_id, book_id)");
        } catch (Exception $e) {
            // Index may already exist, continue
        }
    }

    public function down(): void
    {
        // Remove the indexes
        try {
            $this->execute("DROP INDEX idx_user_reading_progress_book_user ON user_reading_progress");
        } catch (Exception $e) {
            // Index may not exist, continue
        }
        
        try {
            $this->execute("DROP INDEX idx_user_notes_book_user_recent ON user_notes");
        } catch (Exception $e) {
            // Index may not exist, continue
        }
        
        try {
            $this->execute("DROP INDEX idx_books_genre_upload_date ON books");
        } catch (Exception $e) {
            // Index may not exist, continue
        }
        
        try {
            $this->execute("DROP INDEX idx_user_book_access_user_book ON user_book_access");
        } catch (Exception $e) {
            // Index may not exist, continue
        }
    }
}
