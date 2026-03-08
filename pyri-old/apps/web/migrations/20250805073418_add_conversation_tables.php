<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddConversationTables extends AbstractMigration
{
    /**
     * Create conversation tables for NeuronAI Agent integration
     * These tables complement the existing rag_conversation_history table
     * to provide proper conversational context management
     */
    public function up(): void
    {
        // Conversations table - tracks conversation sessions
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

        // Conversation Messages table - stores individual messages in conversations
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

        // Add columns to rag_conversation_history for better integration
        $this->table('rag_conversation_history')
            ->addColumn('neuron_conversation_id', 'integer', [
                'null' => true, 
                'signed' => false,
                'after' => 'user_id',
                'comment' => 'Link to neuron_conversations table'
            ])
            ->addColumn('message_role', 'string', [
                'limit' => 20,
                'null' => true,
                'after' => 'prompt_type',
                'comment' => 'Message role for NeuronAI compatibility'
            ])
            ->addForeignKey('neuron_conversation_id', 'neuron_conversations', 'id', [
                'delete' => 'SET NULL',
                'update' => 'CASCADE'
            ])
            ->update();
    }

    /**
     * Rollback the migration
     */
    public function down(): void
    {
        // Remove foreign key and columns from rag_conversation_history
        $this->table('rag_conversation_history')
            ->dropForeignKey('neuron_conversation_id')
            ->removeColumn('neuron_conversation_id')
            ->removeColumn('message_role')
            ->update();

        // Drop tables in reverse order due to foreign key constraints
        $this->table('neuron_conversation_messages')->drop()->save();
        $this->table('neuron_conversations')->drop()->save();
    }
}