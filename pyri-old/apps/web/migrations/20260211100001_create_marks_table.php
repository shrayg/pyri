<?php

use Phinx\Migration\AbstractMigration;

class CreateMarksTable extends AbstractMigration
{
    public function up()
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS marks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                session_id VARCHAR(64) NULL,
                book_id INT NOT NULL,
                chapter_id INT NULL,
                paragraph_index INT NULL,
                character_offset INT NULL,
                surrounding_content TEXT NULL,
                heartbeat_state VARCHAR(20) NULL COMMENT 'Future: Heartbeat state at time of mark',
                load_score DECIMAL(3,2) NULL COMMENT 'Future: Cognitive load score at time of mark',
                gap_diagnosis TEXT NULL COMMENT 'Future: AI diagnosis of the knowledge gap',
                bridge_concept TEXT NULL COMMENT 'Future: Suggested bridging concept',
                resolved BOOLEAN DEFAULT FALSE,
                resolved_at DATETIME NULL,
                created_at DATETIME(3) NOT NULL,
                INDEX idx_user_book (user_id, book_id),
                INDEX idx_session (session_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Reader confusion marks - I am not following moments'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS marks");
    }
}
