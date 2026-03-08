<?php

use Phinx\Migration\AbstractMigration;

/**
 * Create Journey 2 Sessions Table
 *
 * Stores reading session state for the Journey 2 reading experience.
 *
 * @see PYR-31 BEFORE Flow Orchestration
 */
class CreateJourney2SessionsTable extends AbstractMigration
{
    public function up()
    {
        // Create journey2_sessions table
        $this->execute("
            CREATE TABLE IF NOT EXISTS journey2_sessions (
                id VARCHAR(36) PRIMARY KEY COMMENT 'Session ID (j2-YYYYMMDD-random)',
                user_id INT NOT NULL,
                book_id INT NOT NULL,
                chapter_id INT NOT NULL,

                -- Session lifecycle
                status ENUM('initializing', 'preparing', 'ready', 'active', 'ending', 'completed', 'failed')
                    NOT NULL DEFAULT 'initializing',
                error_message TEXT NULL COMMENT 'Error details if status is failed',

                -- User context snapshot (captured at session start)
                user_objective TEXT NULL COMMENT 'User reading objective for this session',
                user_lattice_snapshot JSON NULL COMMENT 'User Lattice at session start',

                -- BEFORE flow outputs
                chapter_preread JSON NULL COMMENT 'ChapterPreRead output from DSPy',
                target_delta JSON NULL COMMENT 'TargetDelta output from DSPy',

                -- AFTER flow outputs
                summary JSON NULL COMMENT 'Summary output from DSPy',
                lattice_after_snapshot JSON NULL COMMENT 'User Lattice at session end',
                transcript JSON NULL COMMENT 'Full conversation transcript',

                -- Metrics
                duration_minutes INT NULL COMMENT 'Session duration in minutes',

                -- Timestamps
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                ended_at TIMESTAMP NULL,

                -- Foreign keys
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,

                -- Indexes
                INDEX idx_user_sessions (user_id, created_at DESC),
                INDEX idx_book_chapter (book_id, chapter_id),
                INDEX idx_status (status),
                INDEX idx_active_sessions (user_id, book_id, chapter_id, status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Journey 2 reading session state'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS journey2_sessions");
    }
}
