<?php

use Phinx\Migration\AbstractMigration;

class CreatePKGTables extends AbstractMigration
{
    /**
     * Create Personal Knowledge Graph (PKG) tables for Feature 025d
     * 
     * Tables created:
     * - pkg_knowledge_nodes: Core knowledge concepts with Bloom taxonomy levels
     * - pkg_knowledge_evidence: Evidence supporting knowledge assessments
     * - pkg_concept_relationships: Connections between knowledge nodes
     */
    public function up()
    {
        // Create pkg_knowledge_nodes table first (referenced by other tables)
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
                FOREIGN KEY (intellectual_domain_id) REFERENCES user_intellectual_domains(id) ON DELETE SET NULL,
                UNIQUE KEY uk_user_concept (user_id, concept_normalized),
                INDEX idx_bloom_level (bloom_taxonomy_level),
                INDEX idx_confidence (confidence_score),
                INDEX idx_user_id (user_id)
            )
        ");

        // Create pkg_knowledge_evidence table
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

        // Create pkg_concept_relationships table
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
    }

    /**
     * Drop PKG tables
     */
    public function down()
    {
        $this->execute("DROP TABLE IF EXISTS pkg_concept_relationships");
        $this->execute("DROP TABLE IF EXISTS pkg_knowledge_evidence");
        $this->execute("DROP TABLE IF EXISTS pkg_knowledge_nodes");
    }
}