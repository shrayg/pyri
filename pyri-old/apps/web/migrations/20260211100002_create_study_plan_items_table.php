<?php

use Phinx\Migration\AbstractMigration;

class CreateStudyPlanItemsTable extends AbstractMigration
{
    public function up()
    {
        $this->execute("
            CREATE TABLE IF NOT EXISTS study_plan_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                plan_id VARCHAR(64) NOT NULL COMMENT 'Plan identifier e.g. comp-cogsci-2026',
                content_type ENUM('book_chapter', 'paper', 'lecture', 'podcast', 'concept') NOT NULL,
                content_ref JSON NULL COMMENT 'Reference to content: {book_id, chapter_id} or {url}',
                parent_id INT NULL COMMENT 'Parent item for hierarchy (phases)',
                sort_order INT NOT NULL DEFAULT 0,
                status ENUM('not_started', 'in_progress', 'completed', 'skipped') NOT NULL DEFAULT 'not_started',
                priority ENUM('critical', 'high', 'medium', 'low', 'someday') NOT NULL DEFAULT 'medium',
                title VARCHAR(255) NOT NULL,
                description TEXT NULL,
                estimated_time_minutes INT NULL,
                actual_time_minutes INT NULL,
                target_lattice_nodes JSON NULL COMMENT 'Lattice nodes this item targets',
                prerequisite_items JSON NULL COMMENT 'IDs of prerequisite items',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                started_at DATETIME NULL,
                completed_at DATETIME NULL,

                INDEX idx_user_plan (user_id, plan_id),
                INDEX idx_status (status),
                INDEX idx_parent (parent_id),

                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (parent_id) REFERENCES study_plan_items(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Study plan items with reading order and progress tracking'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS study_plan_items");
    }
}
