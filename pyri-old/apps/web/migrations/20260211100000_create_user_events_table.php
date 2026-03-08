<?php

use Phinx\Migration\AbstractMigration;

/**
 * Create User Events Table
 *
 * Unified event stream for all user interactions across reading sessions,
 * highlights, marks, chat messages, and lattice updates.
 *
 * Enables event sourcing pattern for user behavior analysis and state reconstruction.
 */
class CreateUserEventsTable extends AbstractMigration
{
    public function up()
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS user_events (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                session_id VARCHAR(64) NULL COMMENT 'Journey 2 session ID if applicable',
                book_id INT NULL COMMENT 'Book context if applicable',

                event_type ENUM(
                    'highlight',
                    'mark',
                    'chat_message',
                    'session_start',
                    'session_end',
                    'scroll_position',
                    'objective_set',
                    'lattice_update',
                    'heartbeat_correction'
                ) NOT NULL,

                event_data JSON NOT NULL COMMENT 'Event-specific payload',
                content_position JSON NULL COMMENT 'Document position context (chapter, paragraph, etc.)',
                timestamp DATETIME(3) NOT NULL COMMENT 'Event timestamp with millisecond precision',

                -- Foreign keys
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,

                -- Indexes
                INDEX idx_user_session (user_id, session_id),
                INDEX idx_user_book (user_id, book_id),
                INDEX idx_user_type_time (user_id, event_type, timestamp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Unified event stream for all user interactions'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS user_events");
    }
}
