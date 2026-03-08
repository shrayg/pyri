<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ConvertJsonEmbeddingsToVectorType extends AbstractMigration
{
    /**
     * Clean up unused embedding backup tables.
     * These tables were created during the JSON to VECTOR migration but are no longer needed.
     */
    public function up(): void
    {
        // Drop backup tables created during previous migration
        // These tables are no longer needed since the VECTOR conversion is complete
        $this->execute("DROP TABLE IF EXISTS pkg_embeddings_backup");
        $this->execute("DROP TABLE IF EXISTS pkg_evidence_embeddings_backup");
    }

    public function down(): void
    {
        // Recreate the backup tables if needed for rollback
        // (They will be empty, but structure preserved for compatibility)
        $this->execute("CREATE TABLE IF NOT EXISTS pkg_embeddings_backup (
            id INT UNSIGNED NOT NULL DEFAULT 0,
            concept_embedding JSON NULL
        )");
        
        $this->execute("CREATE TABLE IF NOT EXISTS pkg_evidence_embeddings_backup (
            id INT UNSIGNED NOT NULL DEFAULT 0,
            evidence_embedding JSON NULL
        )");
    }
}
