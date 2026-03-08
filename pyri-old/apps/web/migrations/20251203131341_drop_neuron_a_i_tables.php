<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class DropNeuronAITables extends AbstractMigration
{
    /**
     * Drop NeuronAI-related tables - functionality moved to Chat microservice
     *
     * Tables dropped:
     * - neuron_conversation_messages (FK to neuron_conversations)
     * - neuron_conversations
     * - rag_conversation_history (with neuron_conversation_id FK)
     */
    public function up(): void
    {
        // First, remove FK and columns from rag_conversation_history
        if ($this->hasTable('rag_conversation_history')) {
            $table = $this->table('rag_conversation_history');

            // Check and drop FK to neuron_conversations
            if ($table->hasForeignKey('neuron_conversation_id')) {
                $table->dropForeignKey('neuron_conversation_id')->update();
            }

            // Remove NeuronAI-related columns
            if ($table->hasColumn('neuron_conversation_id')) {
                $table->removeColumn('neuron_conversation_id')->update();
            }
            if ($table->hasColumn('message_role')) {
                $table->removeColumn('message_role')->update();
            }

            // Drop the entire table since it's no longer needed
            $table->drop()->save();
        }

        // Drop neuron_conversation_messages first (has FK to neuron_conversations)
        if ($this->hasTable('neuron_conversation_messages')) {
            $this->table('neuron_conversation_messages')->drop()->save();
        }

        // Drop neuron_conversations
        if ($this->hasTable('neuron_conversations')) {
            $this->table('neuron_conversations')->drop()->save();
        }
    }

    /**
     * Restore NeuronAI tables if needed (structure only, no data)
     */
    public function down(): void
    {
        // Recreate neuron_conversations table
        $conversations = $this->table('neuron_conversations', ['id' => false, 'primary_key' => ['id']]);
        $conversations
            ->addColumn('id', 'integer', ['null' => false, 'identity' => true, 'signed' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('conversation_key', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('conversation_type', 'enum', [
                'values' => ['book', 'writing', 'knowledge_graph', 'general'],
                'null' => false,
                'default' => 'general'
            ])
            ->addColumn('context_entity_type', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('context_entity_id', 'integer', ['null' => true])
            ->addColumn('context_metadata', 'json', ['null' => true])
            ->addColumn('total_messages', 'integer', ['default' => 0])
            ->addColumn('total_tokens', 'integer', ['default' => 0])
            ->addColumn('last_activity', 'timestamp', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['user_id'], ['name' => 'idx_neuron_conversations_user_id'])
            ->addIndex(['conversation_type'], ['name' => 'idx_neuron_conversations_type'])
            ->addIndex(['conversation_key'], ['unique' => true, 'name' => 'uk_neuron_conversation_key'])
            ->addIndex(['last_activity'], ['name' => 'idx_neuron_conversations_activity'])
            ->create();

        // Recreate neuron_conversation_messages table
        $messages = $this->table('neuron_conversation_messages', ['id' => false, 'primary_key' => ['id']]);
        $messages
            ->addColumn('id', 'integer', ['null' => false, 'identity' => true, 'signed' => false])
            ->addColumn('conversation_id', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('role', 'enum', [
                'values' => ['system', 'user', 'assistant', 'tool'],
                'null' => false
            ])
            ->addColumn('content', 'text', ['null' => false, 'comment' => 'Encrypted message content'])
            ->addColumn('metadata', 'json', ['null' => true])
            ->addColumn('token_count', 'integer', ['default' => 0])
            ->addColumn('embedding_generated', 'boolean', ['default' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('conversation_id', 'neuron_conversations', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['conversation_id'], ['name' => 'idx_neuron_messages_conversation_id'])
            ->addIndex(['role'], ['name' => 'idx_neuron_messages_role'])
            ->addIndex(['created_at'], ['name' => 'idx_neuron_messages_created_at'])
            ->addIndex(['embedding_generated'], ['name' => 'idx_neuron_messages_embedding'])
            ->create();

        // Recreate rag_conversation_history table
        $ragHistory = $this->table('rag_conversation_history');
        $ragHistory
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('neuron_conversation_id', 'integer', [
                'null' => true,
                'signed' => false,
                'comment' => 'Link to neuron_conversations table'
            ])
            ->addColumn('query', 'text', ['null' => false])
            ->addColumn('response', 'text', ['null' => false])
            ->addColumn('processed_response', 'text', ['null' => true])
            ->addColumn('confidence_score', 'decimal', ['precision' => 4, 'scale' => 3, 'null' => false, 'default' => 0])
            ->addColumn('sources_used', 'text', ['null' => true])
            ->addColumn('prompt_type', 'string', ['limit' => 20, 'null' => true])
            ->addColumn('message_role', 'string', [
                'limit' => 20,
                'null' => true,
                'comment' => 'Message role for NeuronAI compatibility'
            ])
            ->addColumn('context_chunks', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('response_tokens', 'integer', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'])
            ->addIndex(['created_at'])
            ->addIndex(['confidence_score'])
            ->addIndex(['user_id', 'created_at'])
            ->addForeignKey('neuron_conversation_id', 'neuron_conversations', 'id', [
                'delete' => 'SET NULL',
                'update' => 'CASCADE'
            ])
            ->create();
    }
}
