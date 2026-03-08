<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Drop unused chat tables.
 *
 * These tables were created for local chat storage but chat functionality
 * is now handled by the pyri-chat microservice. The tables are empty and
 * no longer referenced in active code.
 */
final class DropUnusedChatTables extends AbstractMigration
{
    public function up(): void
    {
        // Drop chat_messages first (has foreign key to chat_conversations)
        if ($this->hasTable('chat_messages')) {
            $this->table('chat_messages')->drop()->save();
        }

        // Drop chat_conversations
        if ($this->hasTable('chat_conversations')) {
            $this->table('chat_conversations')->drop()->save();
        }
    }

    public function down(): void
    {
        // Recreate chat_conversations table
        if (!$this->hasTable('chat_conversations')) {
            $this->table('chat_conversations', ['id' => true, 'primary_key' => ['id']])
                ->addColumn('user_id', 'integer', ['null' => false])
                ->addColumn('context_entity_type', 'string', ['limit' => 50, 'null' => false])
                ->addColumn('context_entity_id', 'integer', ['null' => true])
                ->addColumn('title', 'string', ['limit' => 255, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addColumn('updated_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['user_id'])
                ->addIndex(['context_entity_type', 'context_entity_id'])
                ->create();
        }

        // Recreate chat_messages table
        if (!$this->hasTable('chat_messages')) {
            $this->table('chat_messages', ['id' => true, 'primary_key' => ['id']])
                ->addColumn('conversation_id', 'integer', ['null' => false])
                ->addColumn('role', 'enum', ['values' => ['user', 'assistant', 'system'], 'null' => false])
                ->addColumn('content', 'text', ['null' => false])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addForeignKey('conversation_id', 'chat_conversations', 'id', ['delete' => 'CASCADE', 'update' => 'CASCADE'])
                ->addIndex(['conversation_id'])
                ->create();
        }
    }
}
