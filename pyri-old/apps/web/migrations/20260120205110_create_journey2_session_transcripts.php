<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateJourney2SessionTranscripts extends AbstractMigration
{
    public function change(): void
    {
        $sessionTable = $this->table('session_transcripts', ['id' => false, 'primary_key' => 'id']);
        $sessionTable
            ->addColumn('id', 'string', ['limit' => 36, 'null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('book_id', 'integer', ['null' => false])
            ->addColumn('chapter_id', 'integer', ['null' => false])
            ->addColumn('status', 'enum', [
                'values' => ['active', 'completed', 'abandoned'],
                'default' => 'active',
                'null' => false
            ])
            ->addColumn('started_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('ended_at', 'timestamp', ['null' => true])
            ->addIndex(['user_id'], ['name' => 'idx_session_user'])
            ->addIndex(['book_id'], ['name' => 'idx_session_book'])
            ->addIndex(['chapter_id'], ['name' => 'idx_session_chapter'])
            ->addIndex(['status'], ['name' => 'idx_session_status'])
            ->addIndex(['started_at'], ['name' => 'idx_session_started'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('book_id', 'books', 'id', ['delete' => 'CASCADE'])
            ->create();

        $turnTable = $this->table('transcript_turns', ['id' => false, 'primary_key' => 'id']);
        $turnTable
            ->addColumn('id', 'string', ['limit' => 36, 'null' => false])
            ->addColumn('session_id', 'string', ['limit' => 36, 'null' => false])
            ->addColumn('role', 'enum', ['values' => ['user', 'pyri'], 'null' => false])
            ->addColumn('content', 'text', ['null' => false])
            ->addColumn('trigger_type', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('intervention_type', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['session_id'], ['name' => 'idx_turn_session'])
            ->addIndex(['role'], ['name' => 'idx_turn_role'])
            ->addIndex(['created_at'], ['name' => 'idx_turn_created'])
            ->addForeignKey('session_id', 'session_transcripts', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
