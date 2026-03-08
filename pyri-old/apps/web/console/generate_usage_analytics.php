#!/usr/bin/env php
<?php
/**
 * Stub: Usage Analytics Generator
 *
 * Populates flat tables used by admin usage analytics dashboard.
 * No computation logic implemented in this stub.
 *
 * Usage:
 *   php console/generate_usage_analytics.php --period=6m --user-type=returning --force --verbose
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

$options = getopt('', ['period::', 'user-type::', 'force', 'verbose']);
$period = $options['period'] ?? '6m';
$validPeriods = ['6m', '12m', 'ytd'];
if (!in_array($period, $validPeriods, true)) { $period = '6m'; }
$userType = $options['user-type'] ?? 'returning';
$validTypes = ['new','returning','all'];
if (!in_array($userType, $validTypes, true)) { $userType = 'returning'; }
$force = isset($options['force']);
$verbose = isset($options['verbose']);

function vlog($msg){ global $verbose; if ($verbose) fwrite(STDOUT, '['.date('c')."] $msg\n"); }

try {
    $pdo = getDbConnection();
    vlog("[STUB] Generate usage analytics for period=$period user_type=$userType force=".($force?'true':'false'));
    // TODO: implement real aggregation and upserts into usage_* tables
    echo "Done (stub).\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
