<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAccessControlTables extends AbstractMigration
{
    /**
     * Create access control and security tables
     */
    public function up(): void
    {
        // API Rate Limits table
        $rateLimits = $this->table('api_rate_limits');
        $rateLimits
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('action_type', 'string', ['limit' => 50, 'null' => false])
            ->addColumn('hour_period', 'string', ['limit' => 13, 'null' => false]) // YYYY-MM-DD HH format
            ->addColumn('request_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'])
            ->addIndex(['action_type'])
            ->addIndex(['hour_period'])
            ->addIndex(['user_id', 'action_type', 'hour_period'], ['unique' => true])
            ->create();
        
        // Security Audit Logs table
        $auditLogs = $this->table('security_audit_logs');
        $auditLogs
            ->addColumn('user_id', 'integer', ['null' => true]) // nullable for system events
            ->addColumn('event_type', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('event_details', 'text', ['null' => true])
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true]) // IPv6 support
            ->addColumn('user_agent', 'text', ['null' => true])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['user_id'])
            ->addIndex(['event_type'])
            ->addIndex(['created_at'])
            ->addIndex(['ip_address'])
            ->create();
        
        // User Sessions table (if not exists)
        if (!$this->hasTable('user_sessions')) {
            $sessions = $this->table('user_sessions');
            $sessions
                ->addColumn('user_id', 'integer', ['null' => false])
                ->addColumn('session_token', 'string', ['limit' => 64, 'null' => false])
                ->addColumn('expires_at', 'timestamp', ['null' => false])
                ->addColumn('last_activity', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
                ->addColumn('user_agent', 'text', ['null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['session_token'], ['unique' => true])
                ->addIndex(['user_id'])
                ->addIndex(['expires_at'])
                ->create();
        }
        
        // Data Access Permissions table
        $permissions = $this->table('data_access_permissions');
        $permissions
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('resource_type', 'string', ['limit' => 50, 'null' => false]) // book, note, embedding
            ->addColumn('resource_id', 'integer', ['null' => false])
            ->addColumn('permission_level', 'string', ['limit' => 20, 'null' => false]) // read, write, admin
            ->addColumn('granted_by', 'integer', ['null' => true]) // user ID who granted permission
            ->addColumn('granted_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('expires_at', 'timestamp', ['null' => true])
            ->addColumn('is_active', 'boolean', ['default' => true])
            ->addIndex(['user_id'])
            ->addIndex(['resource_type', 'resource_id'])
            ->addIndex(['user_id', 'resource_type', 'resource_id'])
            ->addIndex(['expires_at'])
            ->create();
    }
    
    /**
     * Drop access control tables
     */
    public function down(): void
    {
        $this->table('data_access_permissions')->drop()->save();
        $this->table('security_audit_logs')->drop()->save();
        $this->table('api_rate_limits')->drop()->save();
        
        if ($this->hasTable('user_sessions')) {
            $this->table('user_sessions')->drop()->save();
        }
    }
}
