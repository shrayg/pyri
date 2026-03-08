<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddSoftDeleteToWritingWorkspace extends AbstractMigration
{
    /**
     * Add soft delete functionality to writing workspace tables
     */
    public function up(): void
    {
        // Add deleted_at column to writing_projects
        $this->table('writing_projects')
            ->addColumn('deleted_at', 'datetime', ['null' => true, 'after' => 'updated_at'])
            ->update();

        // Add deleted_at column to writing_project_sections
        $this->table('writing_project_sections')
            ->addColumn('deleted_at', 'datetime', ['null' => true, 'after' => 'updated_at'])
            ->update();

        // Add deleted_at column to writing_project_annotations
        $this->table('writing_project_annotations')
            ->addColumn('deleted_at', 'datetime', ['null' => true, 'after' => 'updated_at'])
            ->update();

        // Add index for soft delete queries
        $this->table('writing_projects')
            ->addIndex(['deleted_at'])
            ->update();
    }

    /**
     * Remove soft delete functionality
     */
    public function down(): void
    {
        // Remove indexes first
        $this->table('writing_projects')
            ->removeIndex(['deleted_at'])
            ->update();

        // Remove deleted_at columns
        $this->table('writing_projects')
            ->removeColumn('deleted_at')
            ->update();

        $this->table('writing_project_sections')
            ->removeColumn('deleted_at')
            ->update();

        $this->table('writing_project_annotations')
            ->removeColumn('deleted_at')
            ->update();
    }
}
