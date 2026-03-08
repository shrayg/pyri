<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateChatMicroserviceJobsTable extends AbstractMigration
{
    /**
     * Create chat microservice jobs queue table
     */
    public function change(): void
    {
        $table = $this->table('chat_microservice_jobs');

        $table
            ->addColumn('job_type', 'enum', [
                'values' => ['book_upload'],
                'null' => false,
                'comment' => 'Type of job to process'
            ])
            ->addColumn('book_id', 'integer', [
                'null' => false,
                'comment' => 'Book ID to process'
            ])
            ->addColumn('status', 'enum', [
                'values' => ['pending', 'processing', 'completed', 'failed'],
                'default' => 'pending',
                'null' => false,
                'comment' => 'Job processing status'
            ])
            ->addColumn('priority', 'integer', [
                'default' => 0,
                'null' => false,
                'comment' => 'Job priority (higher = more urgent)'
            ])
            ->addColumn('attempts', 'integer', [
                'default' => 0,
                'null' => false,
                'comment' => 'Number of processing attempts'
            ])
            ->addColumn('max_attempts', 'integer', [
                'default' => 3,
                'null' => false,
                'comment' => 'Maximum retry attempts'
            ])
            ->addColumn('payload', 'json', [
                'null' => true,
                'comment' => 'Job-specific data payload'
            ])
            ->addColumn('error_message', 'text', [
                'null' => true,
                'comment' => 'Error message from last failed attempt'
            ])
            ->addColumn('scheduled_at', 'timestamp', [
                'null' => true,
                'comment' => 'When job should be processed (for delayed jobs)'
            ])
            ->addColumn('started_at', 'timestamp', [
                'null' => true,
                'comment' => 'When job processing started'
            ])
            ->addColumn('completed_at', 'timestamp', [
                'null' => true,
                'comment' => 'When job was completed'
            ])
            ->addColumn('created_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'null' => false
            ])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP',
                'null' => false
            ])
            ->addIndex(['status', 'priority', 'scheduled_at'], [
                'name' => 'idx_job_queue_processing'
            ])
            ->addIndex(['book_id', 'job_type'], [
                'name' => 'idx_book_job_type'
            ])
            ->addForeignKey('book_id', 'books', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE'
            ])
            ->create();
    }
}
