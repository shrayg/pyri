<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddWritingProjectOutlinesTable extends AbstractMigration
{
    /**
     * Create writing_project_outlines table for persistent document outlines
     */
    public function up(): void
    {
        $table = $this->table('writing_project_outlines');
        $table
            ->addColumn('project_id', 'integer', ['null' => false])
            ->addColumn('outline_item_id', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('level', 'integer', ['limit' => 1, 'null' => false, 'default' => 1])
            ->addColumn('type', 'enum', [
                'values' => ['introduction', 'background', 'methodology', 'results', 'discussion', 'conclusion', 'content', 'custom'],
                'null' => false,
                'default' => 'content'
            ])
            ->addColumn('sort_order', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('is_auto_generated', 'boolean', ['null' => false, 'default' => false])
            ->addColumn('content_selector', 'string', ['limit' => 255, 'null' => true, 'comment' => 'CSS selector or position info for linked content'])
            ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('deleted_at', 'timestamp', ['null' => true])
            ->addForeignKey('project_id', 'writing_projects', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['project_id'])
            ->addIndex(['sort_order'])
            ->addIndex(['type'])
            ->addIndex(['deleted_at'])
            ->addIndex(['project_id', 'outline_item_id'], ['unique' => true, 'name' => 'unique_project_outline_item'])
            ->create();
    }

    /**
     * Drop writing_project_outlines table
     */
    public function down(): void
    {
        $this->table('writing_project_outlines')->drop()->save();
    }
}