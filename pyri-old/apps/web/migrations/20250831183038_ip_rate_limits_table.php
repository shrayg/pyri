<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class IpRateLimitsTable extends AbstractMigration
{
    /**
     * Create IP-based rate limiting table for DDoS protection
     */
    public function up(): void
    {
        // IP Rate Limits table for unauthenticated endpoints
        $table = $this->table('ip_rate_limits', ['id' => false, 'primary_key' => ['ip_address', 'endpoint']]);
        $table
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => false]) // IPv6 support
            ->addColumn('endpoint', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('request_count', 'integer', ['default' => 1])
            ->addColumn('first_request', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('last_request', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addColumn('blocked_until', 'timestamp', ['null' => true])
            ->addColumn('block_count', 'integer', ['default' => 0])
            ->addIndex(['blocked_until'])
            ->addIndex(['last_request'])
            ->addIndex(['ip_address', 'endpoint'], ['unique' => true])
            ->create();
            
        echo "IP rate limits table created successfully\n";
    }

    /**
     * Drop the IP rate limits table
     */
    public function down(): void
    {
        $this->table('ip_rate_limits')->drop()->save();
    }
}
