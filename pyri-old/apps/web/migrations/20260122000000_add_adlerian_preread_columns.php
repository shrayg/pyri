<?php

use Phinx\Migration\AbstractMigration;

/**
 * Add Adlerian Two-Phase Pre-Read Columns
 *
 * Extends journey2_sessions table to support Mortimer Adler's "How to Read a Book"
 * two-phase pre-read methodology:
 * - Phase 1 (Inspectional Read): Structural analysis with Sonnet
 * - Phase 2 (Analytical Read): Section-by-section deep analysis with Opus
 *
 * @see User conversation: "I still prefer approach 2" for Lattice-first sequential processing
 * @see Adler's Rules 1-4 (Inspectional) and Rules 5-8 (Analytical)
 */
class AddAdlerianPrereadColumns extends AbstractMigration
{
    public function up()
    {
        // Add columns for tracking Adlerian two-phase pre-read
        $this->execute("
            ALTER TABLE journey2_sessions
            -- Pre-read phase tracking
            ADD COLUMN preread_phase ENUM(
                'not_started',
                'inspectional_running',
                'inspectional_complete',
                'analytical_running',
                'complete',
                'failed'
            ) NOT NULL DEFAULT 'not_started'
            COMMENT 'Current phase of Adlerian two-phase pre-read'
            AFTER chapter_preread,

            -- Phase 1: Inspectional Read output (Adler Rules 1-4)
            ADD COLUMN inspectional_read JSON NULL
            COMMENT 'InspectionalReadOutput: classification, thesis, structure, problem'
            AFTER preread_phase,

            -- Phase 2: Analytical Read output (Adler Rules 5-8)
            ADD COLUMN analytical_read JSON NULL
            COMMENT 'AnalyticalReadOutput: section analyses, key_concepts, arguments'
            AFTER inspectional_read,

            -- Lattice evolution trace for observability
            ADD COLUMN lattice_evolution JSON NULL
            COMMENT 'Trace of Lattice updates across all sections'
            AFTER analytical_read,

            -- Index for querying by pre-read phase
            ADD INDEX idx_preread_phase (preread_phase)
        ");
    }

    public function down()
    {
        $this->execute("
            ALTER TABLE journey2_sessions
            DROP INDEX idx_preread_phase,
            DROP COLUMN preread_phase,
            DROP COLUMN inspectional_read,
            DROP COLUMN analytical_read,
            DROP COLUMN lattice_evolution
        ");
    }
}
