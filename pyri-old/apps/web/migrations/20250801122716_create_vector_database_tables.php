<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateVectorDatabaseTables extends AbstractMigration
{
    /**
     * Create vector database tables for embeddings and knowledge graph functionality.
     * 
     * This migration implements the vector database schema for Feature 025:
     * - book_vectors: Text embeddings for book content chunks
     * - user_note_vectors: Embeddings for user notes and annotations
     * - book_embedding_status: Processing status tracking for books
     * - user_note_embedding_status: Processing status tracking for user notes
     * - knowledge_connections: Future knowledge graph connections
     */
    public function up(): void
    {
        // 1. Book Vector Storage - Use raw SQL since Phinx doesn't support VECTOR(1536) type
        $this->execute("
            CREATE TABLE book_vectors (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                book_content_id INT NOT NULL,
                book_id INT NOT NULL,
                chunk_sequence INT NOT NULL,
                chunk_text TEXT NOT NULL,
                chunk_word_count INT NOT NULL DEFAULT 0,
                overlap_start_words INT NOT NULL DEFAULT 0,
                overlap_end_words INT NOT NULL DEFAULT 0,
                embedding_vector VECTOR(1536) NOT NULL COMMENT 'Native MySQL 9.1 vector type for embeddings',
                embedding_model VARCHAR(50) NOT NULL DEFAULT 'text-embedding-3-small',
                embedding_dimensions INT NOT NULL DEFAULT 1536,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                FOREIGN KEY (book_content_id) REFERENCES book_content(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
                INDEX idx_book_vectors_book_id (book_id),
                INDEX idx_book_vectors_book_content_id (book_content_id),
                INDEX idx_book_vectors_model (embedding_model),
                INDEX idx_book_vectors_sequence (book_content_id, chunk_sequence),
                FULLTEXT INDEX ft_chunk_text (chunk_text)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. User Notes Vector Storage - Use raw SQL since Phinx doesn't support VECTOR(1536) type
        $this->execute("
            CREATE TABLE user_note_vectors (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_note_id INT NOT NULL,
                user_id INT NOT NULL,
                book_id INT NOT NULL,
                book_content_id INT NULL,
                note_text TEXT NOT NULL COMMENT 'Encrypted in application layer before storage',
                selected_text TEXT NULL COMMENT 'Encrypted in application layer before storage',
                combined_text TEXT NOT NULL COMMENT 'Encrypted combination of note_text and selected_text',
                embedding_vector VECTOR(1536) NOT NULL COMMENT 'Native MySQL 9.1 vector type for embeddings',
                embedding_model VARCHAR(50) NOT NULL DEFAULT 'text-embedding-3-small',
                embedding_dimensions INT NOT NULL DEFAULT 1536,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                FOREIGN KEY (user_note_id) REFERENCES user_notes(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
                FOREIGN KEY (book_content_id) REFERENCES book_content(id) ON DELETE SET NULL,
                INDEX idx_user_note_vectors_user_id (user_id),
                INDEX idx_user_note_vectors_book_id (book_id),
                INDEX idx_user_note_vectors_note_id (user_note_id),
                INDEX idx_user_note_vectors_model (embedding_model),
                FULLTEXT INDEX ft_combined_text (combined_text)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 3. Book Embedding Status Tracking
        $bookEmbeddingStatus = $this->table('book_embedding_status');
        $bookEmbeddingStatus
            ->addColumn('book_id', 'integer', ['null' => false])
            ->addColumn('book_content_id', 'integer', ['null' => false])
            ->addColumn('status', 'enum', [
                'values' => ['pending', 'processing', 'completed', 'failed'],
                'null' => false,
                'default' => 'pending'
            ])
            ->addColumn('chunks_total', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('chunks_processed', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('embedding_model', 'string', [
                'limit' => 50, 
                'null' => false, 
                'default' => 'text-embedding-3-small'
            ])
            ->addColumn('error_message', 'text', ['null' => true])
            ->addColumn('started_at', 'timestamp', ['null' => true])
            ->addColumn('completed_at', 'timestamp', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP', 
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('book_content_id', 'book_content', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['book_content_id'], ['name' => 'uk_book_content_embedding', 'unique' => true])
            ->addIndex(['book_id'], ['name' => 'idx_book_embedding_status_book_id'])
            ->addIndex(['status'], ['name' => 'idx_book_embedding_status_status'])
            ->addIndex(['embedding_model'], ['name' => 'idx_book_embedding_status_model'])
            ->create();

        // 4. User Note Embedding Status Tracking
        $userNoteEmbeddingStatus = $this->table('user_note_embedding_status');
        $userNoteEmbeddingStatus
            ->addColumn('user_note_id', 'integer', ['null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('status', 'enum', [
                'values' => ['pending', 'processing', 'completed', 'failed'],
                'null' => false,
                'default' => 'pending'
            ])
            ->addColumn('embedding_model', 'string', [
                'limit' => 50, 
                'null' => false, 
                'default' => 'text-embedding-3-small'
            ])
            ->addColumn('error_message', 'text', ['null' => true])
            ->addColumn('started_at', 'timestamp', ['null' => true])
            ->addColumn('completed_at', 'timestamp', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP', 
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addForeignKey('user_note_id', 'user_notes', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['user_note_id'], ['name' => 'uk_user_note_embedding', 'unique' => true])
            ->addIndex(['user_id'], ['name' => 'idx_user_note_embedding_status_user_id'])
            ->addIndex(['status'], ['name' => 'idx_user_note_embedding_status_status'])
            ->addIndex(['embedding_model'], ['name' => 'idx_user_note_embedding_status_model'])
            ->create();

        // 5. Knowledge Graph Connections (Future Extension)
        $knowledgeConnections = $this->table('knowledge_connections');
        $knowledgeConnections
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('source_type', 'enum', [
                'values' => ['book_chunk', 'user_note', 'user_paper', 'research_paper', 'web_content'],
                'null' => false
            ])
            ->addColumn('source_id', 'integer', ['null' => false])
            ->addColumn('target_type', 'enum', [
                'values' => ['book_chunk', 'user_note', 'user_paper', 'research_paper', 'web_content'],
                'null' => false
            ])
            ->addColumn('target_id', 'integer', ['null' => false])
            ->addColumn('connection_type', 'enum', [
                'values' => ['semantic_similarity', 'contextual_reference', 'topical_relation', 'temporal_sequence'],
                'null' => false
            ])
            ->addColumn('similarity_score', 'decimal', [
                'precision' => 5, 
                'scale' => 4, 
                'null' => false
            ])
            ->addColumn('connection_strength', 'enum', [
                'values' => ['weak', 'moderate', 'strong'],
                'null' => false,
                'default' => 'moderate'
            ])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['user_id'], ['name' => 'idx_knowledge_connections_user_id'])
            ->addIndex(['source_type', 'source_id'], ['name' => 'idx_knowledge_connections_source'])
            ->addIndex(['target_type', 'target_id'], ['name' => 'idx_knowledge_connections_target'])
            ->addIndex(['similarity_score'], ['name' => 'idx_knowledge_connections_similarity'])
            ->addIndex(['connection_type'], ['name' => 'idx_knowledge_connections_type'])
            ->create();
    }

    public function down(): void
    {
        // Drop tables in reverse dependency order
        // No need to convert VECTOR columns back - just drop the tables
        $this->table('knowledge_connections')->drop()->save();
        $this->table('user_note_embedding_status')->drop()->save();
        $this->table('book_embedding_status')->drop()->save();
        $this->table('user_note_vectors')->drop()->save();
        $this->table('book_vectors')->drop()->save();
    }
}