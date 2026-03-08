#!/usr/bin/env php
<?php
/**
 * Dev Seeder: AI Performance Metrics sample data
 *
 * Inserts sample rows for a given period into the flat reporting tables so the
 * admin dashboard can render meaningful values.
 *
 * Usage:
 *   php console/seed_ai_performance_metrics_dev.php --period=7d
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

$options = getopt('', ['period::']);
$period = $options['period'] ?? '7d';
$valid = ['7d','30d','90d','ytd'];
if (!in_array($period, $valid, true)) {
    fwrite(STDERR, "Invalid period. Use one of: " . implode(',', $valid) . "\n");
    exit(1);
}

$now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

try {
    $pdo = getDbConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    // Clear existing for this period
    foreach ([
        'ai_feedback_highlights',
        'ai_confidence_distribution_periods',
        'ai_domain_performance_periods',
        'ai_metrics_summary_periods',
    ] as $table) {
        $stmt = $pdo->prepare("DELETE FROM {$table} WHERE period = :period");
        $stmt->execute([':period' => $period]);
    }

    // Summary
    $stmt = $pdo->prepare('INSERT INTO ai_metrics_summary_periods
        (period, satisfaction_rate, response_accuracy, avg_response_time_ms, user_corrections_rate,
         delta_satisfaction, delta_accuracy, delta_response_time_ms, delta_corrections_rate, created_at)
        VALUES (:period, :sat, :acc, :rt_ms, :corr, :d_sat, :d_acc, :d_rt_ms, :d_corr, :created_at)');
    $stmt->execute([
        ':period' => $period,
        ':sat' => 0.86,
        ':acc' => 0.91,
        ':rt_ms' => 850,
        ':corr' => 0.07,
        ':d_sat' => 0.02,
        ':d_acc' => -0.01,
        ':d_rt_ms' => -120,
        ':d_corr' => -0.005,
        ':created_at' => $now,
    ]);

    // Domain performance
    $domains = [
        ['Math', 0.93],
        ['Science', 0.89],
        ['History', 0.87],
        ['Literature', 0.84],
        ['Programming', 0.9],
    ];
    $stmt = $pdo->prepare('INSERT INTO ai_domain_performance_periods (period, domain, score, created_at)
                           VALUES (:period, :domain, :score, :created_at)');
    foreach ($domains as [$domain, $score]) {
        $stmt->execute([
            ':period' => $period,
            ':domain' => $domain,
            ':score' => $score,
            ':created_at' => $now,
        ]);
    }

    // Confidence distribution
    $buckets = [
        ['0-20%', 5],
        ['20-40%', 18],
        ['40-60%', 46],
        ['60-80%', 120],
        ['80-100%', 310],
    ];
    $stmt = $pdo->prepare('INSERT INTO ai_confidence_distribution_periods (period, bucket_label, count, created_at)
                           VALUES (:period, :bucket, :count, :created_at)');
    foreach ($buckets as [$label, $count]) {
        $stmt->execute([
            ':period' => $period,
            ':bucket' => $label,
            ':count' => $count,
            ':created_at' => $now,
        ]);
    }

    // Feedback highlights
    $feedback = [
        ['positive', 0.92, 'Helpful explanations with precise steps.', 'Programming', date('Y-m-d', strtotime('-1 day'))],
        ['positive', 0.88, 'Great at summarizing complex topics.', 'Science', date('Y-m-d', strtotime('-2 days'))],
        ['negative', 0.12, 'Occasional factual mistakes in niche history.', 'History', date('Y-m-d', strtotime('-3 days'))],
        ['negative', 0.09, 'Sometimes verbose without additional value.', null, date('Y-m-d', strtotime('-4 days'))],
    ];
    $stmt = $pdo->prepare('INSERT INTO ai_feedback_highlights (period, type, score_percent, text, domain, occurred_on, created_at)
                           VALUES (:period, :type, :score_percent, :text, :domain, :occurred_on, :created_at)');
    foreach ($feedback as [$type, $score, $text, $domain, $occurred]) {
        $stmt->execute([
            ':period' => $period,
            ':type' => $type,
            ':score_percent' => $score,
            ':text' => $text,
            ':domain' => $domain,
            ':occurred_on' => $occurred,
            ':created_at' => $now,
        ]);
    }

    $pdo->commit();
    echo "Seeded sample AI metrics for period={$period}\n";
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
