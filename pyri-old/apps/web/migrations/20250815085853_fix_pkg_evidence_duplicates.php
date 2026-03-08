<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class FixPkgEvidenceDuplicates extends AbstractMigration
{
    /**
     * Fix PKG evidence duplicates by:
     * 1. Removing duplicate evidence records (keeping the oldest one)
     * 2. Adding unique constraint to prevent future duplicates
     */
    public function up(): void
    {
        // Step 1: Remove duplicate evidence records
        // Keep only the first (oldest) record for each unique combination
        $this->execute("
            DELETE e1 FROM pkg_knowledge_evidence e1
            INNER JOIN pkg_knowledge_evidence e2 
            WHERE e1.id > e2.id 
            AND e1.knowledge_node_id = e2.knowledge_node_id
            AND e1.evidence_type = e2.evidence_type
            AND e1.source_type = e2.source_type
            AND e1.source_id = e2.source_id
            AND e1.bloom_level_demonstrated = e2.bloom_level_demonstrated
            AND e1.evidence_strength = e2.evidence_strength
            AND (e1.evidence_text = e2.evidence_text OR (e1.evidence_text IS NULL AND e2.evidence_text IS NULL))
        ");
        
        // Step 2: Add unique constraint to prevent future duplicates (if not exists)
        $indexExists = $this->query("
            SELECT COUNT(*) as count 
            FROM information_schema.statistics 
            WHERE table_schema = DATABASE() 
            AND table_name = 'pkg_knowledge_evidence' 
            AND index_name = 'unique_evidence'
        ")->fetch()['count'];
        
        if ($indexExists == 0) {
            $this->execute("
                ALTER TABLE pkg_knowledge_evidence 
                ADD UNIQUE KEY unique_evidence (
                    knowledge_node_id, 
                    evidence_type, 
                    source_type, 
                    source_id, 
                    bloom_level_demonstrated, 
                    evidence_strength,
                    evidence_text(255)
                )
            ");
        }
    }
    
    public function down(): void
    {
        // Remove the unique constraint
        $this->execute("
            ALTER TABLE pkg_knowledge_evidence 
            DROP KEY unique_evidence
        ");
    }
}
