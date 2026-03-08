<?php

use Phinx\Migration\AbstractMigration;

/**
 * Create Journey 2 Behavioral Signals Table
 *
 * Stores behavioral signals collected during reading sessions for analysis.
 *
 * @see PYR-34 Data Collection & Behavioral Signals
 */
class CreateJourney2BehavioralSignalsTable extends AbstractMigration
{
    public function up()
    {
        // Create journey2_behavioral_signals table
        $this->execute("
            CREATE TABLE IF NOT EXISTS journey2_behavioral_signals (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                session_id VARCHAR(36) NOT NULL COMMENT 'Reference to journey2_sessions.id',

                -- Event classification
                event_type ENUM('session_start', 'session_end', 'trigger', 'response', 'lattice_update', 'scroll', 'time_on_page')
                    NOT NULL COMMENT 'Type of behavioral event',
                trigger_type ENUM('highlight', 'question', 'comment', 'pyri_initiated') NULL
                    COMMENT 'Type of trigger if event_type is trigger',

                -- Event data
                content TEXT NULL COMMENT 'Event content (truncated for storage)',
                response_id VARCHAR(36) NULL COMMENT 'DSPy run_id if this was a response event',

                -- Location context
                chapter_id INT NULL,
                character_start INT NULL COMMENT 'Character offset in chapter',
                character_end INT NULL COMMENT 'Character offset end',

                -- Timing
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                -- Indexes
                INDEX idx_user_signals (user_id, created_at DESC),
                INDEX idx_session_signals (session_id, created_at),
                INDEX idx_event_type (event_type, created_at DESC),
                INDEX idx_trigger_analysis (session_id, trigger_type, created_at),

                -- Foreign keys
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (session_id) REFERENCES journey2_sessions(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Journey 2 behavioral signals for analysis'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS journey2_behavioral_signals");
    }
}
