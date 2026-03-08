<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddVectorSearchLogs extends AbstractMigration
{
    /**
     * Create vector search logs table for analytics and monitoring
     */
    public function up(): void
    {
        return;
        $table = $this->table('vector_search_logs');
        $table
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('query_text', 'text', ['null' => false])
            ->addColumn('search_type', 'string', ['limit' => 20, 'null' => false])
            ->addColumn('result_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('execution_time_ms', 'decimal', ['precision' => 8, 'scale' => 2, 'null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'])
            ->addIndex(['created_at'])
            ->addIndex(['search_type'])
            ->addIndex(['user_id', 'created_at'])
            ->create();
    }
    
    /**
     * Drop vector search logs table
     */
    public function down(): void
    {
        $this->table('vector_search_logs')->drop()->save();
    }
}
