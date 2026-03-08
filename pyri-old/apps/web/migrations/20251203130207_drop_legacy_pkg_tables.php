<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropLegacyPkgTables extends AbstractMigration
{
    /**
     * Drop legacy PKG tables - functionality moved to Persona microservice
     *
     * Tables dropped:
     * - pkg_concept_relationships (FK to pkg_knowledge_nodes)
     * - pkg_knowledge_evidence (FK to pkg_knowledge_nodes)
     * - pkg_knowledge_nodes
     * - knowledge_connections
     */
    public function up(): void
    {
        // Drop tables with foreign key dependencies first
        if ($this->hasTable('pkg_concept_relationships')) {
            $this->table('pkg_concept_relationships')->drop()->save();
        }

        if ($this->hasTable('pkg_knowledge_evidence')) {
            $this->table('pkg_knowledge_evidence')->drop()->save();
        }

        // Drop main PKG table
        if ($this->hasTable('pkg_knowledge_nodes')) {
            $this->table('pkg_knowledge_nodes')->drop()->save();
        }

        // Drop knowledge_connections table
        if ($this->hasTable('knowledge_connections')) {
            $this->table('knowledge_connections')->drop()->save();
        }
    }

    /**
     * Restore PKG tables if needed (structure only, no data)
     */
    public function down(): void
    {
        // Recreate pkg_knowledge_nodes table
        $this->execute("
            CREATE TABLE IF NOT EXISTS pkg_knowledge_nodes (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                concept VARCHAR(255) NOT NULL,
                concept_normalized VARCHAR(255) NOT NULL COMMENT 'Normalized version for matching',
                intellectual_domain_id INT NULL,
                bloom_taxonomy_level INT DEFAULT 1 COMMENT '1=Remember, 2=Understand, 3=Apply, 4=Analyze, 5=Evaluate, 6=Create',
                confidence_score DECIMAL(3,2) DEFAULT 0.00,
                evidence_count INT DEFAULT 0,
                first_encountered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                last_reinforced_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                UNIQUE KEY uk_user_concept (user_id, concept_normalized),
                INDEX idx_bloom_level (bloom_taxonomy_level),
                INDEX idx_confidence (confidence_score),
                INDEX idx_user_id (user_id)
            )
        ");

        // Recreate pkg_knowledge_evidence table
        $this->execute("
            CREATE TABLE IF NOT EXISTS pkg_knowledge_evidence (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                knowledge_node_id INT UNSIGNED NOT NULL,
                evidence_type ENUM('reading_progress', 'user_note', 'highlight', 'chat_interaction') NOT NULL,
                source_type ENUM('book', 'note', 'highlight', 'chat') NOT NULL,
                source_id INT NOT NULL,
                bloom_level_demonstrated INT NOT NULL,
                evidence_strength DECIMAL(3,2) DEFAULT 0.50,
                evidence_text TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                FOREIGN KEY (knowledge_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
                INDEX idx_evidence_type (evidence_type),
                INDEX idx_bloom_demonstrated (bloom_level_demonstrated),
                INDEX idx_knowledge_node_id (knowledge_node_id)
            )
        ");

        // Recreate pkg_concept_relationships table
        $this->execute("
            CREATE TABLE IF NOT EXISTS pkg_concept_relationships (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                source_node_id INT UNSIGNED NOT NULL,
                target_node_id INT UNSIGNED NOT NULL,
                relationship_type ENUM('contradicts', 'supports', 'builds_upon', 'applies_to', 'synthesizes') NOT NULL,
                relationship_strength DECIMAL(3,2) DEFAULT 0.50,
                discovered_through ENUM('reading_sequence', 'note_analysis', 'vector_similarity', 'chat_interaction') NOT NULL,
                supporting_evidence TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (source_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
                FOREIGN KEY (target_node_id) REFERENCES pkg_knowledge_nodes(id) ON DELETE CASCADE,
                UNIQUE KEY uk_relationship (source_node_id, target_node_id, relationship_type),
                INDEX idx_user_id (user_id),
                INDEX idx_relationship_type (relationship_type)
            )
        ");

        // Recreate knowledge_connections table
        $knowledgeConnections = $this->table('knowledge_connections');
        $knowledgeConnections
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('source_type', 'enum', [
                'values' => ['book_chunk', 'note', 'highlight', 'chat_message'],
                'null' => false
            ])
            ->addColumn('source_id', 'integer', ['null' => false])
            ->addColumn('target_type', 'enum', [
                'values' => ['book_chunk', 'note', 'highlight', 'chat_message'],
                'null' => false
            ])
            ->addColumn('target_id', 'integer', ['null' => false])
            ->addColumn('connection_type', 'enum', [
                'values' => ['semantic_similarity', 'user_defined', 'ai_suggested', 'cross_reference'],
                'null' => false,
                'default' => 'semantic_similarity'
            ])
            ->addColumn('similarity_score', 'decimal', [
                'precision' => 5,
                'scale' => 4,
                'null' => true
            ])
            ->addColumn('metadata', 'json', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addIndex(['user_id'], ['name' => 'idx_knowledge_connections_user_id'])
            ->addIndex(['source_type', 'source_id'], ['name' => 'idx_knowledge_connections_source'])
            ->addIndex(['target_type', 'target_id'], ['name' => 'idx_knowledge_connections_target'])
            ->addIndex(['similarity_score'], ['name' => 'idx_knowledge_connections_similarity'])
            ->addIndex(['connection_type'], ['name' => 'idx_knowledge_connections_type'])
            ->create();
    }
}
