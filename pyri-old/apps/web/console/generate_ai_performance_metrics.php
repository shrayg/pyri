<?php
/**
 * Stub: AI Performance Metrics Generator
 *
 * Populates flat tables used by admin AI metrics dashboard.
 * No computation logic implemented in this stub.
 *
 * Usage:
 *   php console/generate_ai_performance_metrics.php --period=7d --force --verbose
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

$options = getopt('', ['period::', 'force::', 'verbose::']);
$period = $options['period'] ?? '7d';
$validPeriods = ['7d', '30d', '90d', 'ytd'];
if (!in_array($period, $validPeriods, true)) {
    $period = '7d';
}
$force = isset($options['force']);
$verbose = isset($options['verbose']);

function logln($msg) {
    global $verbose;
    if ($verbose) echo date('c') . ' ' . $msg . PHP_EOL;
}

try {
    $pdo = getDbConnection();
    logln("[STUB] Generating AI performance metrics for period={$period}");

    // In a real implementation, compute metrics from logs and usage, then upsert.
    // Below is only a placeholder outline with no actual data changes.

    // Example outline:
    // 1) $pdo->beginTransaction();
    // 2) Upsert into ai_metrics_summary_periods
    // 3) Upsert multiple rows into ai_domain_performance_periods
    // 4) Upsert multiple rows into ai_confidence_distribution_periods
    // 5) Upsert multiple rows into ai_feedback_highlights
    // 6) $pdo->commit();

    logln('[STUB] No-op completed. Implement computation and upserts here.');
    echo "Done (stub)." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
