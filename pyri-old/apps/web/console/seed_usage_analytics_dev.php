#!/usr/bin/env php
<?php
/**
 * Dev Seeder: Usage Analytics sample data
 */
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

$options = getopt('', ['period::', 'user-type::']);
$period = $options['period'] ?? '6m';
$validPeriods = ['6m','12m','ytd'];
if (!in_array($period, $validPeriods, true)) { fwrite(STDERR, "Invalid period\n"); exit(1);} 
$userType = $options['user-type'] ?? 'returning';
$validTypes = ['new','returning','all'];
if (!in_array($userType, $validTypes, true)) { fwrite(STDERR, "Invalid user type\n"); exit(1);} 

$now = (new DateTimeImmutable())->format('Y-m-d H:i:s');

try {
    $pdo = getDbConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    // Clear existing for this period
    foreach (['usage_cohort_retention_periods','usage_feature_adoption_periods','usage_journey_completion_periods'] as $t) {
        $stmt = $pdo->prepare("DELETE FROM {$t} WHERE period = :period");
        $stmt->execute([':period' => $period]);
    }

    // Cohort retention (3 months)
    $cohorts = [
        ['2025-05', 1245, 1.00, 0.87, 0.76, 0.68, 0.51, 0.00],
        ['2025-04', 1782, 1.00, 0.85, 0.72, 0.63, 0.42, 0.00],
        ['2025-03', 1521, 1.00, 0.86, 0.74, 0.65, 0.44, 0.32],
    ];
    $stmt = $pdo->prepare('INSERT INTO usage_cohort_retention_periods
        (period, cohort_month, users, week_1, week_2, week_3, week_4, week_8, week_12, created_at)
        VALUES (:period, :cohort, :users, :w1, :w2, :w3, :w4, :w8, :w12, :created_at)');
    foreach ($cohorts as [$cohort,$users,$w1,$w2,$w3,$w4,$w8,$w12]) {
        $stmt->execute([
            ':period' => $period,
            ':cohort' => $cohort,
            ':users' => $users,
            ':w1' => $w1,
            ':w2' => $w2,
            ':w3' => $w3,
            ':w4' => $w4,
            ':w8' => $w8,
            ':w12' => $w12,
            ':created_at' => $now,
        ]);
    }

    // Feature adoption
    $features = [
        ['Read','Core',24872,0.983,0.042],
        ['Reflect','Premium',15348,0.675,0.128],
        ['Write','Premium',8924,0.421,0.185],
    ];
    $stmt = $pdo->prepare('INSERT INTO usage_feature_adoption_periods
        (period, feature, tag, used_count, adoption_rate, trend_change, created_at)
        VALUES (:period, :feature, :tag, :used_count, :adoption, :trend, :created_at)');
    foreach ($features as [$feature,$tag,$used,$adopt,$trend]) {
        $stmt->execute([
            ':period' => $period,
            ':feature' => $feature,
            ':tag' => $tag,
            ':used_count' => $used,
            ':adoption' => $adopt,
            ':trend' => $trend,
            ':created_at' => $now,
        ]);
    }

    // Journey completion (userType specific)
    foreach (['new','returning'] as $ut) {
        $stmt = $pdo->prepare('DELETE FROM usage_journey_completion_periods WHERE period=:period AND user_type=:ut');
        $stmt->execute([':period' => $period, ':ut' => $ut]);
    }
    $journey = [
        ['Onboarding', 1.00, 5432],
        ['First Content Loaded', 0.86, 4672],
        ['AI Interaction', 0.74, 4020],
        ['Notes Creation', 0.48, 2607],
        ['Return Visit', 0.32, 1738],
    ];
    $stmt = $pdo->prepare('INSERT INTO usage_journey_completion_periods
        (period, user_type, stage_order, stage, completion_rate, users_count, created_at)
        VALUES (:period, :ut, :order, :stage, :rate, :users, :created_at)');
    $order = 1;
    foreach ($journey as [$stage,$rate,$users]) {
        $stmt->execute([
            ':period' => $period,
            ':ut' => $userType,
            ':order' => $order++,
            ':stage' => $stage,
            ':rate' => $rate,
            ':users' => $users,
            ':created_at' => $now,
        ]);
    }

    $pdo->commit();
    echo "Seeded usage analytics for period={$period} user_type={$userType}\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
