<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddRAGConversationHistory extends AbstractMigration
{
    /**
     * Create RAG conversation history table
     */
    public function up(): void
    {
        $table = $this->table('rag_conversation_history');
        $table
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('query', 'text', ['null' => false])
            ->addColumn('response', 'text', ['null' => false])
            ->addColumn('processed_response', 'text', ['null' => true]) // JSON data
            ->addColumn('confidence_score', 'decimal', ['precision' => 4, 'scale' => 3, 'null' => false, 'default' => 0])
            ->addColumn('sources_used', 'text', ['null' => true]) // JSON array of sources
            ->addColumn('prompt_type', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('context_chunks', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('response_tokens', 'integer', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'])
            ->addIndex(['created_at'])
            ->addIndex(['confidence_score'])
            ->addIndex(['user_id', 'created_at'])
            ->create();
    }
    
    /**
     * Drop RAG conversation history table
     */
    public function down(): void
    {
        $this->table('rag_conversation_history')->drop()->save();
    }
}
