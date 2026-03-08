<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class ConvertPkgEmbeddingsToVectorType extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function up(): void
    {
        // Check if concept_embedding column exists and back up data if it does
        $result = $this->fetchAll("SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'pkg_knowledge_nodes' AND COLUMN_NAME = 'concept_embedding'");
        if ($result[0]['count'] > 0) {
            $this->execute("CREATE TABLE IF NOT EXISTS pkg_embeddings_backup AS SELECT id, concept_embedding FROM pkg_knowledge_nodes WHERE concept_embedding IS NOT NULL");
            $this->execute("ALTER TABLE pkg_knowledge_nodes DROP COLUMN concept_embedding");
        }
        
        // Check if evidence_embedding column exists and back up data if it does  
        $result = $this->fetchAll("SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'pkg_knowledge_evidence' AND COLUMN_NAME = 'evidence_embedding'");
        if ($result[0]['count'] > 0) {
            $this->execute("CREATE TABLE IF NOT EXISTS pkg_evidence_embeddings_backup AS SELECT id, evidence_embedding FROM pkg_knowledge_evidence WHERE evidence_embedding IS NOT NULL");
            $this->execute("ALTER TABLE pkg_knowledge_evidence DROP COLUMN evidence_embedding");
        }
        
        // Add VECTOR columns
        $this->execute("ALTER TABLE pkg_knowledge_nodes ADD COLUMN concept_embedding VECTOR(1536) NULL COMMENT 'OpenAI text-embedding-3-small vector (1536 dimensions) for semantic similarity'");
        
        // Check if embedding_dimensions column exists
        $result = $this->fetchAll("SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_NAME = 'pkg_knowledge_nodes' AND COLUMN_NAME = 'embedding_dimensions'");
        if ($result[0]['count'] == 0) {
            $this->execute("ALTER TABLE pkg_knowledge_nodes ADD COLUMN embedding_dimensions INT NOT NULL DEFAULT 1536 COMMENT 'Number of dimensions in the embedding vector'");
        }
        
        $this->execute("ALTER TABLE pkg_knowledge_evidence ADD COLUMN evidence_embedding VECTOR(1536) NULL COMMENT 'OpenAI embedding for the evidence text content'");
    }

    public function down(): void
    {
        // Revert back to JSON columns using raw SQL
        $this->execute("ALTER TABLE pkg_knowledge_nodes DROP COLUMN concept_embedding");
        $this->execute("ALTER TABLE pkg_knowledge_nodes DROP COLUMN embedding_dimensions");
        $this->execute("ALTER TABLE pkg_knowledge_nodes ADD COLUMN concept_embedding JSON NULL COMMENT 'OpenAI text-embedding-3-small vector (1536 dimensions) for semantic similarity'");
        
        $this->execute("ALTER TABLE pkg_knowledge_evidence DROP COLUMN evidence_embedding");
        $this->execute("ALTER TABLE pkg_knowledge_evidence ADD COLUMN evidence_embedding JSON NULL COMMENT 'OpenAI embedding for the evidence text content'");
        
        // Clean up backup tables
        $this->execute("DROP TABLE IF EXISTS pkg_embeddings_backup");
        $this->execute("DROP TABLE IF EXISTS pkg_evidence_embeddings_backup");
    }
}
