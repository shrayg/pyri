<?php

use Phinx\Migration\AbstractMigration;

/**
 * Create deadletter table for failed Lattice writes
 *
 * When DSPy or PHP fails to persist a Lattice update to Neo4j,
 * the failure is recorded here for later retry or manual inspection.
 *
 * This enables:
 * - Retry logic for transient Neo4j failures
 * - Visibility into persistent failures
 * - Data recovery if Neo4j becomes unavailable during a session
 *
 * @see PYR-72 Create Phinx migration for deadletter table
 */
class CreateLatticeWriteFailuresTable extends AbstractMigration
{
    public function up()
    {
        $this->execute("
            CREATE TABLE journey2_lattice_write_failures (
                id INT NOT NULL AUTO_INCREMENT,
                session_id VARCHAR(36) NOT NULL
                    COMMENT 'FK to journey2_sessions.id',
                user_id INT NOT NULL
                    COMMENT 'User who owns the lattice',
                node_uuid VARCHAR(32) NULL
                    COMMENT 'Lattice node UUID if known (deterministic from user_id + canonical_name)',
                canonical_name VARCHAR(255) NOT NULL
                    COMMENT 'Canonical concept name',
                operation ENUM('create', 'update', 'delete') NOT NULL DEFAULT 'update'
                    COMMENT 'What operation failed',
                payload JSON NOT NULL
                    COMMENT 'Full payload that failed to write',
                error_message TEXT NOT NULL
                    COMMENT 'Error message from the failed write',
                error_code VARCHAR(50) NULL
                    COMMENT 'Error code if available (e.g., HTTP status)',
                retry_count INT UNSIGNED NOT NULL DEFAULT 0
                    COMMENT 'Number of retry attempts',
                max_retries INT UNSIGNED NOT NULL DEFAULT 3
                    COMMENT 'Maximum retry attempts before giving up',
                status ENUM('pending', 'retrying', 'succeeded', 'failed') NOT NULL DEFAULT 'pending'
                    COMMENT 'Current status of this failure record',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    COMMENT 'When the failure first occurred',
                last_retry_at TIMESTAMP NULL DEFAULT NULL
                    COMMENT 'When the last retry was attempted',
                resolved_at TIMESTAMP NULL DEFAULT NULL
                    COMMENT 'When the failure was resolved (success or max retries)',
                PRIMARY KEY (id),
                INDEX idx_session_id (session_id),
                INDEX idx_user_id (user_id),
                INDEX idx_status (status),
                INDEX idx_status_retry (status, retry_count, last_retry_at),
                INDEX idx_created_at (created_at),
                CONSTRAINT fk_lattice_failures_session
                    FOREIGN KEY (session_id) REFERENCES journey2_sessions(id)
                    ON DELETE CASCADE,
                CONSTRAINT fk_lattice_failures_user
                    FOREIGN KEY (user_id) REFERENCES users(id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Deadletter table for failed Lattice Neo4j writes'
        ");
    }

    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS journey2_lattice_write_failures");
    }
}
