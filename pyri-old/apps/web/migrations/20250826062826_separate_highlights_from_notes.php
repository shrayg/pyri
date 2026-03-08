<?php

use Phinx\Migration\AbstractMigration;

class SeparateHighlightsFromNotes extends AbstractMigration
{
    /**
     * Migrate Up.
     * This migration separates highlights from notes to implement Readwise-like functionality.
     */
    public function up()
    {
        // Step 1: Create the highlights table
        $this->execute("
            CREATE TABLE IF NOT EXISTS highlights (
                id INT PRIMARY KEY AUTO_INCREMENT,
                user_id INT NOT NULL,
                book_id INT NOT NULL,
                selected_text TEXT NOT NULL,
                highlight_color VARCHAR(20) DEFAULT 'yellow',
                chapter_number INT NOT NULL,
                page_number INT NULL,
                character_start INT NULL,
                character_end INT NULL,
                before_text TEXT NULL,
                after_text TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
                INDEX idx_user_book (user_id, book_id),
                INDEX idx_chapter (book_id, chapter_number),
                INDEX idx_character_position (book_id, chapter_number, character_start, character_end)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // Step 2: Add highlight_id column to user_notes table (nullable for now)
        // Check if column doesn't already exist
        $column_exists = $this->fetchRow("
            SELECT COUNT(*) as count 
            FROM information_schema.columns 
            WHERE table_schema = DATABASE() 
            AND table_name = 'user_notes' 
            AND column_name = 'highlight_id'
        ");
        
        if (!$column_exists || $column_exists['count'] == 0) {
            $this->execute("
                ALTER TABLE user_notes 
                ADD COLUMN highlight_id INT NULL AFTER book_id
            ");
        }

        // Step 3: Clean up orphaned notes (notes with invalid book_ids)
        echo "Cleaning up orphaned notes with invalid book references...\n";
        $this->execute("
            DELETE un FROM user_notes un
            LEFT JOIN books b ON un.book_id = b.id
            WHERE b.id IS NULL
        ");
        
        // Step 4: Migrate existing highlight data from user_notes to highlights table
        // Only migrate notes that have selected_text (i.e., they are highlights)
        $this->execute("
            INSERT INTO highlights (
                user_id, book_id, selected_text, highlight_color, 
                chapter_number, page_number, character_start, character_end, 
                before_text, after_text, created_at, updated_at
            )
            SELECT 
                un.user_id, un.book_id, un.selected_text, 
                COALESCE(un.highlight_color, 'yellow'),
                un.chapter_number, un.page_number, un.character_start, un.character_end,
                un.before_text, un.after_text, un.created_at, un.updated_at
            FROM user_notes un
            INNER JOIN books b ON un.book_id = b.id  -- Ensure book exists
            WHERE un.selected_text IS NOT NULL AND un.selected_text != ''
        ");

        // Step 5: Update user_notes to reference the newly created highlights
        $this->execute("
            UPDATE user_notes un
            INNER JOIN highlights h ON 
                un.user_id = h.user_id 
                AND un.book_id = h.book_id 
                AND un.selected_text = h.selected_text
                AND un.chapter_number = h.chapter_number
                AND COALESCE(un.character_start, -1) = COALESCE(h.character_start, -1)
                AND COALESCE(un.character_end, -1) = COALESCE(h.character_end, -1)
            SET un.highlight_id = h.id
            WHERE un.selected_text IS NOT NULL AND un.selected_text != ''
        ");

        // Step 6: Add foreign key constraint for highlight_id
        $this->execute("
            ALTER TABLE user_notes
            ADD CONSTRAINT fk_user_notes_highlight 
            FOREIGN KEY (highlight_id) REFERENCES highlights(id) ON DELETE CASCADE
        ");

        // Step 7: Remove columns that have been moved to highlights table
        // We do this last to ensure data integrity
        $this->execute("
            ALTER TABLE user_notes 
            DROP COLUMN selected_text,
            DROP COLUMN highlight_color,
            DROP COLUMN character_start,
            DROP COLUMN character_end,
            DROP COLUMN before_text,
            DROP COLUMN after_text
        ");

        // Step 8: Update vector_user_notes table structure
        // The vector_user_notes table continues to reference user_notes (for the note text)
        // but we need to update how it handles the selected_text field
        $exists = $this->fetchRow("
            SELECT COUNT(*) as count 
            FROM information_schema.tables 
            WHERE table_schema = DATABASE() 
            AND table_name = 'vector_user_notes'
        ");
        
        if ($exists && $exists['count'] > 0) {
            // The selected_text column in vector_user_notes will now need to be populated
            // via a JOIN with the highlights table through user_notes.highlight_id
            // We just update the comment to reflect this change
            $this->execute("
                ALTER TABLE vector_user_notes
                MODIFY COLUMN selected_text TEXT NULL COMMENT 'Populated via JOIN: user_notes -> highlights.selected_text'
            ");
            
            // Clear selected_text as it will now come from highlights table
            $this->execute("
                UPDATE vector_user_notes
                SET selected_text = NULL
            ");
        }

        echo "Migration completed successfully. Highlights have been separated from notes.\n";
    }

    /**
     * Migrate Down.
     * This reverses the separation, merging highlights back into notes.
     */
    public function down()
    {
        // Step 1: Re-add columns to user_notes table
        $this->execute("
            ALTER TABLE user_notes 
            ADD COLUMN selected_text TEXT NULL AFTER note_text,
            ADD COLUMN highlight_color VARCHAR(20) NULL AFTER selected_text,
            ADD COLUMN character_start INT NULL AFTER page_number,
            ADD COLUMN character_end INT NULL AFTER character_start,
            ADD COLUMN before_text TEXT NULL AFTER character_end,
            ADD COLUMN after_text TEXT NULL AFTER before_text
        ");

        // Step 2: Copy highlight data back to user_notes
        $this->execute("
            UPDATE user_notes un
            INNER JOIN highlights h ON un.highlight_id = h.id
            SET 
                un.selected_text = h.selected_text,
                un.highlight_color = h.highlight_color,
                un.character_start = h.character_start,
                un.character_end = h.character_end,
                un.before_text = h.before_text,
                un.after_text = h.after_text
        ");

        // Step 3: Remove foreign key constraint
        $this->execute("
            ALTER TABLE user_notes
            DROP FOREIGN KEY fk_user_notes_highlight
        ");

        // Step 4: Remove highlight_id column from user_notes
        $this->execute("
            ALTER TABLE user_notes 
            DROP COLUMN highlight_id
        ");

        // Step 5: Restore vector_user_notes if it exists
        $exists = $this->fetchRow("
            SELECT COUNT(*) as count 
            FROM information_schema.tables 
            WHERE table_schema = DATABASE() 
            AND table_name = 'vector_user_notes'
        ");
        
        if ($exists && $exists['count'] > 0) {
            // Restore selected_text directly from user_notes
            $this->execute("
                UPDATE vector_user_notes vn
                INNER JOIN user_notes un ON vn.user_note_id = un.id
                SET vn.selected_text = un.selected_text
                WHERE un.selected_text IS NOT NULL
            ");
            
            // Restore the original comment
            $this->execute("
                ALTER TABLE vector_user_notes
                MODIFY COLUMN selected_text TEXT NULL COMMENT 'Encrypted in application layer before storage'
            ");
        }

        // Step 6: Drop the highlights table
        $this->execute("DROP TABLE IF EXISTS highlights");

        echo "Rollback completed successfully. Highlights have been merged back into notes.\n";
    }
}