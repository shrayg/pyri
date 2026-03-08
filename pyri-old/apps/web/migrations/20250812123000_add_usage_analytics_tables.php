<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddUsageAnalyticsTables extends AbstractMigration
{
    public function change(): void
    {
        // usage_cohort_retention_periods
        $this->table('usage_cohort_retention_periods', ['id' => false, 'primary_key' => ['period','cohort_month']])
            ->addColumn('period', 'string', ['limit' => 10, 'null' => false]) // 6m|12m|ytd
            ->addColumn('cohort_month', 'char', ['limit' => 7, 'null' => false]) // YYYY-MM
            ->addColumn('users', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('week_1', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('week_2', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('week_3', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('week_4', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('week_8', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('week_12', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['period'])
            ->addIndex(['cohort_month'])
            ->create();

        // usage_feature_adoption_periods
        $this->table('usage_feature_adoption_periods', ['id' => false, 'primary_key' => ['period','feature']])
            ->addColumn('period', 'string', ['limit' => 10, 'null' => false])
            ->addColumn('feature', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('tag', 'string', ['limit' => 24, 'null' => true])
            ->addColumn('used_count', 'integer', ['null' => false, 'default' => 0])
            ->addColumn('adoption_rate', 'decimal', ['precision' => 6, 'scale' => 4, 'null' => true]) // 0..1
            ->addColumn('trend_change', 'decimal', ['precision' => 6, 'scale' => 4, 'null' => true]) // +/- fraction
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['period'])
            ->addIndex(['feature'])
            ->create();

        // usage_journey_completion_periods
        $this->table('usage_journey_completion_periods', ['id' => false, 'primary_key' => ['period','user_type','stage_order']])
            ->addColumn('period', 'string', ['limit' => 10, 'null' => false])
            ->addColumn('user_type', 'string', ['limit' => 16, 'null' => false]) // new|returning|all
            ->addColumn('stage_order', 'integer', ['null' => false])
            ->addColumn('stage', 'string', ['limit' => 64, 'null' => false])
            ->addColumn('completion_rate', 'decimal', ['precision' => 6, 'scale' => 4, 'null' => true])
            ->addColumn('users_count', 'integer', ['null' => true])
            ->addColumn('created_at', 'datetime', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
            ->addIndex(['period'])
            ->addIndex(['user_type'])
            ->create();
    }
}
