<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateCircuitBreakerTable extends AbstractMigration
{
    /**
     * Create circuit_breaker_state table for tracking microservice health
     *
     * Circuit breaker states:
     * - closed: Normal operation, all calls allowed
     * - open: Service detected as down, all calls rejected
     * - half_open: Testing recovery, limited calls allowed
     */
    public function change(): void
    {
        $table = $this->table('circuit_breaker_state');

        $table
            ->addColumn('service_name', 'string', ['limit' => 100, 'comment' => 'Name of the service (e.g., chat_microservice)'])
            ->addColumn('state', 'enum', [
                'values' => ['closed', 'open', 'half_open'],
                'default' => 'closed',
                'comment' => 'Current circuit breaker state'
            ])
            ->addColumn('failure_count', 'integer', ['default' => 0, 'comment' => 'Consecutive failure count'])
            ->addColumn('success_count', 'integer', ['default' => 0, 'comment' => 'Success count in half-open state'])
            ->addColumn('last_failure_time', 'datetime', ['null' => true, 'comment' => 'Timestamp of last failure'])
            ->addColumn('last_success_time', 'datetime', ['null' => true, 'comment' => 'Timestamp of last success'])
            ->addColumn('circuit_opened_at', 'datetime', ['null' => true, 'comment' => 'When circuit was opened'])
            ->addColumn('next_retry_at', 'datetime', ['null' => true, 'comment' => 'When to attempt half-open'])
            ->addColumn('updated_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'update' => 'CURRENT_TIMESTAMP'])
            ->addIndex(['service_name'], ['unique' => true, 'name' => 'idx_service_name_unique'])
            ->addIndex(['service_name', 'state'], ['name' => 'idx_service_state'])
            ->create();

        // Insert default record for chat microservice
        $this->execute("
            INSERT INTO circuit_breaker_state (service_name, state, failure_count, updated_at)
            VALUES ('chat_microservice', 'closed', 0, NOW())
            ON DUPLICATE KEY UPDATE state = state
        ");
    }
}
