<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAiPerformanceMetricsTables extends AbstractMigration
{
    public function up(): void
    {
        // ai_metrics_summary_periods
        if (!$this->hasTable('ai_metrics_summary_periods')) {
            $this->table('ai_metrics_summary_periods')
                ->addColumn('period', 'string', ['limit' => 16]) // 7d, 30d, 90d, ytd
                ->addColumn('satisfaction_rate', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('response_accuracy', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('avg_response_time_ms', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => true])
                ->addColumn('user_corrections_rate', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('delta_satisfaction', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('delta_accuracy', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('delta_response_time_ms', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => true])
                ->addColumn('delta_corrections_rate', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['period'])
                ->create();
        }

        // ai_domain_performance_periods
        if (!$this->hasTable('ai_domain_performance_periods')) {
            $this->table('ai_domain_performance_periods')
                ->addColumn('period', 'string', ['limit' => 16])
                ->addColumn('domain', 'string', ['limit' => 100])
                ->addColumn('score', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['period'])
                ->addIndex(['domain'])
                ->create();
        }

        // ai_confidence_distribution_periods
        if (!$this->hasTable('ai_confidence_distribution_periods')) {
            $this->table('ai_confidence_distribution_periods')
                ->addColumn('period', 'string', ['limit' => 16])
                ->addColumn('bucket_label', 'string', ['limit' => 50])
                ->addColumn('count', 'integer', ['default' => 0])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['period'])
                ->addIndex(['bucket_label'])
                ->create();
        }

        // ai_feedback_highlights
        if (!$this->hasTable('ai_feedback_highlights')) {
            $this->table('ai_feedback_highlights')
                ->addColumn('period', 'string', ['limit' => 16])
                ->addColumn('type', 'enum', ['values' => ['positive', 'negative']])
                ->addColumn('score_percent', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true])
                ->addColumn('text', 'text', ['null' => true])
                ->addColumn('domain', 'string', ['limit' => 100, 'null' => true])
                ->addColumn('occurred_on', 'date', ['null' => true])
                ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                ->addIndex(['period'])
                ->addIndex(['type'])
                ->addIndex(['occurred_on'])
                ->create();
        }
    }

    public function down(): void
    {
        foreach ([
            'ai_feedback_highlights',
            'ai_confidence_distribution_periods',
            'ai_domain_performance_periods',
            'ai_metrics_summary_periods'
        ] as $table) {
            if ($this->hasTable($table)) {
                $this->table($table)->drop()->save();
            }
        }
    }
}
