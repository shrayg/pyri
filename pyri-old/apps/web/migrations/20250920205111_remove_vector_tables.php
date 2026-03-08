<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class RemoveVectorTables extends AbstractMigration
{
    /**
     * Remove vector-related tables since embeddings are now handled by Chat Microservice
     */
    public function up(): void
    {
        // Remove tables with vector columns
        if ($this->hasTable('book_vectors')) {
            $this->table('book_vectors')->drop()->save();
        }

        if ($this->hasTable('user_note_vectors')) {
            $this->table('user_note_vectors')->drop()->save();
        }

        // Remove embedding status tracking tables
        if ($this->hasTable('book_embedding_status')) {
            $this->table('book_embedding_status')->drop()->save();
        }

        if ($this->hasTable('user_note_embedding_status')) {
            $this->table('user_note_embedding_status')->drop()->save();
        }
    }

    /**
     * Recreate vector tables if rollback is needed
     * Note: This will recreate the structure but not restore data
     */
    public function down(): void
    {
        // Recreate book_vectors table
        $bookVectors = $this->table('book_vectors', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'encoding' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci'
        ]);

        $bookVectors
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false])
            ->addColumn('book_content_id', 'integer', ['null' => false])
            ->addColumn('book_id', 'integer', ['null' => false])
            ->addColumn('chunk_sequence', 'integer', ['null' => false])
            ->addColumn('chunk_text', 'text', ['null' => false])
            ->addColumn('chunk_word_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('overlap_start_words', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('overlap_end_words', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('embedding_vector', 'text', ['null' => false, 'comment' => 'Vector data - requires manual vector(1536) conversion'])
            ->addColumn('embedding_model', 'string', ['limit' => 50, 'null' => false, 'default' => 'text-embedding-3-small'])
            ->addColumn('embedding_dimensions', 'integer', ['null' => false, 'default' => 1536])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['book_content_id'])
            ->addIndex(['book_id'])
            ->addIndex(['chunk_text'], ['type' => 'fulltext'])
            ->addIndex(['embedding_model'])
            ->addForeignKey('book_content_id', 'book_content', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();

        // Recreate user_note_vectors table
        $userNoteVectors = $this->table('user_note_vectors', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'encoding' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci'
        ]);

        $userNoteVectors
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false])
            ->addColumn('user_note_id', 'integer', ['null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('book_id', 'integer', ['null' => false])
            ->addColumn('book_content_id', 'integer', ['null' => true])
            ->addColumn('note_text', 'text', ['null' => false])
            ->addColumn('selected_text', 'text', ['null' => true])
            ->addColumn('combined_text', 'text', ['null' => false])
            ->addColumn('embedding_vector', 'text', ['null' => false, 'comment' => 'Vector data - requires manual vector(1536) conversion'])
            ->addColumn('embedding_model', 'string', ['limit' => 50, 'null' => false, 'default' => 'text-embedding-3-small'])
            ->addColumn('embedding_dimensions', 'integer', ['null' => false, 'default' => 1536])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_note_id'])
            ->addIndex(['user_id'])
            ->addIndex(['book_id'])
            ->addIndex(['book_content_id'])
            ->addIndex(['combined_text'], ['type' => 'fulltext'])
            ->addIndex(['embedding_model'])
            ->addForeignKey('user_note_id', 'user_notes', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('book_content_id', 'book_content', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->create();

        // Recreate book_embedding_status table
        $bookEmbeddingStatus = $this->table('book_embedding_status', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'encoding' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci'
        ]);

        $bookEmbeddingStatus
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false])
            ->addColumn('book_id', 'integer', ['null' => false])
            ->addColumn('book_content_id', 'integer', ['null' => false])
            ->addColumn('status', 'enum', ['values' => ['pending', 'processing', 'completed', 'failed'], 'null' => false, 'default' => 'pending'])
            ->addColumn('chunks_total', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('chunks_processed', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('embedding_model', 'string', ['limit' => 50, 'null' => false, 'default' => 'text-embedding-3-small'])
            ->addColumn('error_message', 'text', ['null' => true])
            ->addColumn('started_at', 'timestamp', ['null' => true])
            ->addColumn('completed_at', 'timestamp', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['book_id'])
            ->addIndex(['book_content_id'], ['unique' => true])
            ->addIndex(['status'])
            ->addIndex(['embedding_model'])
            ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('book_content_id', 'book_content', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();

        // Recreate user_note_embedding_status table
        $userNoteEmbeddingStatus = $this->table('user_note_embedding_status', [
            'id' => false,
            'primary_key' => ['id'],
            'engine' => 'InnoDB',
            'encoding' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci'
        ]);

        $userNoteEmbeddingStatus
            ->addColumn('id', 'integer', ['identity' => true, 'signed' => false])
            ->addColumn('user_note_id', 'integer', ['null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('status', 'enum', ['values' => ['pending', 'processing', 'completed', 'failed'], 'null' => false, 'default' => 'pending'])
            ->addColumn('embedding_model', 'string', ['limit' => 50, 'null' => false, 'default' => 'text-embedding-3-small'])
            ->addColumn('error_message', 'text', ['null' => true])
            ->addColumn('started_at', 'timestamp', ['null' => true])
            ->addColumn('completed_at', 'timestamp', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['null' => true, 'default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_note_id'], ['unique' => true])
            ->addIndex(['user_id'])
            ->addIndex(['status'])
            ->addIndex(['embedding_model'])
            ->addForeignKey('user_note_id', 'user_notes', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
            ->create();
    }
}