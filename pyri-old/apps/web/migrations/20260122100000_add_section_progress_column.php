<?php

use Phinx\Migration\AbstractMigration;

/**
 * Add section progress tracking to journey2_sessions
 *
 * Enables per-section progress updates for Adlerian Analytical Read:
 * - sections_total: How many sections the chapter has
 * - sections_completed: How many have been processed
 *
 * This allows the frontend to poll and show "Processing section 3 of 7..."
 */
class AddSectionProgressColumn extends AbstractMigration
{
    public function up()
    {
        $this->execute("
            ALTER TABLE journey2_sessions
            ADD COLUMN sections_total INT NULL DEFAULT NULL
            COMMENT 'Total number of sections identified by inspectional read'
            AFTER preread_phase,

            ADD COLUMN sections_completed INT NOT NULL DEFAULT 0
            COMMENT 'Number of sections processed so far by analytical read'
            AFTER sections_total
        ");
    }

    public function down()
    {
        $this->execute("
            ALTER TABLE journey2_sessions
            DROP COLUMN sections_total,
            DROP COLUMN sections_completed
        ");
    }
}
