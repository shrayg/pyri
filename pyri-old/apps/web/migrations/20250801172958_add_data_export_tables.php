<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddDataExportTables extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    /**
     * Create data export tables
     */
    public function up(): void
    {
        // Data Exports metadata table
        $exports = $this->table('data_exports');
        $exports
            ->addColumn('export_id', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('export_type', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('format', 'string', ['limit' => 10, 'null' => false])
            ->addColumn('file_size', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'pending'])
            ->addColumn('expires_at', 'timestamp', ['null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['export_id'], ['unique' => true])
            ->addIndex(['user_id'])
            ->addIndex(['status'])
            ->addIndex(['expires_at'])
            ->create();
        
        // Data Export Files table (stores actual export content)
        $exportFiles = $this->table('data_export_files');
        $exportFiles
            ->addColumn('export_id', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('file_content', 'text', ['limit' => \Phinx\Db\Adapter\MysqlAdapter::TEXT_LONG, 'null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['export_id'], ['unique' => true])
            ->create();
    }
    
    /**
     * Drop data export tables
     */
    public function down(): void
    {
        $this->table('data_export_files')->drop()->save();
        $this->table('data_exports')->drop()->save();
    }
}
