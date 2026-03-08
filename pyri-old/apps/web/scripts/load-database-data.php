<?php
/**
 * Database Data Loader Script
 * 
 * This script loads initial and test data into the database.
 * It's called from the Docker entrypoint script and can be run manually.
 * 
 * Usage:
 *   php scripts/load-database-data.php [--test-data] [--force]
 * 
 * Options:
 *   --test-data    Also load test data (for development)
 *   --force        Force reload even if data exists
 */

// Parse command line arguments
$loadTestData = in_array('--test-data', $argv);
$force = in_array('--force', $argv);
$environment = getenv('APP_ENV') ?: 'development';

// Load database configuration
require_once __DIR__ . '/../config/config.inc.php';

// Use environment variables if available, fallback to constants
$db_host = $_ENV['DB_HOST'] ?? (defined('DB_HOST') ? DB_HOST : 'mysql');
$db_user = $_ENV['DB_USER'] ?? (defined('DB_USER') ? DB_USER : 'root');  
$db_password = $_ENV['DB_PASSWORD'] ?? (defined('DB_PASSWORD') ? DB_PASSWORD : 'pyri_root_pw');
$db_name = $_ENV['DB_NAME'] ?? (defined('DB_NAME') ? DB_NAME : 'pyri');

// Connect to database
$mysqli = new mysqli($db_host, $db_user, $db_password, $db_name);

if ($mysqli->connect_error) {
    echo "Database connection failed: " . $mysqli->connect_error . PHP_EOL;
    exit(1);
}

echo "Connected to database successfully (Environment: $environment)" . PHP_EOL;

/**
 * Execute SQL file with proper error handling
 */
function executeSqlFile($mysqli, $filePath, $description) {
    if (!file_exists($filePath)) {
        echo "File not found: $filePath" . PHP_EOL;
        return false;
    }
    
    echo "Loading $description from: $filePath" . PHP_EOL;
    
    $sql = file_get_contents($filePath);
    
    // Remove USE statements as we're already connected to the right database
    $sql = preg_replace('/^USE\s+.*;$/m', '', $sql);
    
    // Remove comments and empty lines for better parsing
    $sql = preg_replace('/^--.*$/m', '', $sql);
    $sql = preg_replace('/^\s*$/m', '', $sql);
    
    try {
        // Execute multi-query with better error handling
        if ($mysqli->multi_query($sql)) {
            echo "$description loaded successfully" . PHP_EOL;
            
            // Process all result sets to clear them
            do {
                if ($result = $mysqli->store_result()) {
                    $result->free();
                }
                if ($mysqli->errno) {
                    echo "Warning during $description execution: " . $mysqli->error . PHP_EOL;
                }
            } while ($mysqli->more_results() && $mysqli->next_result());
            
            return true;
        } else {
            echo "Error loading $description: " . $mysqli->error . PHP_EOL;
            return false;
        }
    } catch (Exception $e) {
        echo "Exception during $description loading: " . $e->getMessage() . PHP_EOL;
        return false;
    }
}

/**
 * Check if initial data already exists
 */
function hasInitialData($mysqli) {
    $result = $mysqli->query("SELECT COUNT(*) as count FROM user_roles");
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['count'] > 0;
    }
    return false;
}

/**
 * Check if test data already exists
 */
function hasTestData($mysqli) {
    $result = $mysqli->query("SELECT COUNT(*) as count FROM users");
    if ($result) {
        $row = $result->fetch_assoc();
        return $row['count'] > 0;
    }
    return false;
}

/**
 * Seed AI Performance Metrics test data by invoking the console seeder
 */
function seedAIPerformanceMetrics(array $periods = ['7d']) {
    $script = realpath(__DIR__ . '/../console/seed_ai_performance_metrics_dev.php');
    if (!$script || !file_exists($script)) {
        echo "AI metrics seeder not found: " . (__DIR__ . '/../console/seed_ai_performance_metrics_dev.php') . PHP_EOL;
        return false;
    }
    $php = PHP_BINARY ?: 'php';
    $allOk = true;
    foreach ($periods as $p) {
        $cmd = $php . ' ' . escapeshellarg($script) . ' --period=' . escapeshellarg($p);
        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        if (!empty($out)) {
            echo implode(PHP_EOL, $out) . PHP_EOL;
        }
        if ($code !== 0) {
            echo "Warning: AI metrics seeding failed for period={$p}" . PHP_EOL;
            $allOk = false;
        }
    }
    return $allOk;
}

/**
 * Seed Usage Analytics test data by invoking the console seeder
 */
function seedUsageAnalytics(array $periods = ['6m'], string $userType = 'returning') {
    $script = realpath(__DIR__ . '/../console/seed_usage_analytics_dev.php');
    if (!$script || !file_exists($script)) {
        echo "Usage analytics seeder not found: " . (__DIR__ . '/../console/seed_usage_analytics_dev.php') . PHP_EOL;
        return false;
    }
    $php = PHP_BINARY ?: 'php';
    $allOk = true;
    foreach ($periods as $p) {
        $cmd = $php . ' ' . escapeshellarg($script) . ' --period=' . escapeshellarg($p) . ' --user-type=' . escapeshellarg($userType);
        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        if (!empty($out)) { echo implode(PHP_EOL, $out) . PHP_EOL; }
        if ($code !== 0) { echo "Warning: Usage analytics seeding failed for period={$p}" . PHP_EOL; $allOk = false; }
    }
    return $allOk;
}

// Load initial data (always needed)
if ($force || !hasInitialData($mysqli)) {
    $success = executeSqlFile($mysqli, __DIR__ . '/../config/db-initial-data.sql', 'initial data');
    if (!$success) {
        exit(1);
    }
} else {
    echo "Initial data already exists (use --force to reload)" . PHP_EOL;
}

// Load test data (development/testing environments or if explicitly requested)
if ($loadTestData || $environment === 'development' || $environment === 'testing') {
    if ($force || !hasTestData($mysqli)) {
        $success = executeSqlFile($mysqli, __DIR__ . '/../config/db-test-data.sql', 'test data');
        if (!$success) {
            echo "Warning: Test data loading failed" . PHP_EOL;
        } else {
            // Also seed AI Performance Metrics test data for common periods
            $seedOk = seedAIPerformanceMetrics(['7d','30d','90d','ytd']);
            if ($seedOk) { echo "AI performance metrics test data seeded." . PHP_EOL; }
            // Seed Usage Analytics test data
            $uaOk = seedUsageAnalytics(['6m','12m','ytd'], 'returning');
            if ($uaOk) { echo "Usage analytics test data seeded." . PHP_EOL; }
        }
    } else {
        echo "Test data already exists (use --force to reload)" . PHP_EOL;
        echo "Skipping AI performance metrics seeding (use --force to reseed)." . PHP_EOL;
        echo "Skipping usage analytics seeding (use --force to reseed)." . PHP_EOL;
    }
}

// Note: Intellectual domain mappings are now handled by migrations
// See: migrations/20250801130000_enhance_gutenberg_categories.php
echo "Intellectual domain mappings will be handled by migrations" . PHP_EOL;

// Verify data loading
$tables_to_check = [
    'user_roles' => 'User roles',
    'genres' => 'Book genres',
    'cognitive_preference_flags' => 'Cognitive flags',
    'reminder_frequencies' => 'Reminder frequencies',
    'gutenberg_topics' => 'Gutenberg topics',
    'default_intellectual_domains' => 'Default intellectual domains'
];

echo PHP_EOL . "Data verification:" . PHP_EOL;
foreach ($tables_to_check as $table => $description) {
    $result = $mysqli->query("SELECT COUNT(*) as count FROM $table");
    if ($result) {
        $row = $result->fetch_assoc();
        echo "  $description: {$row['count']} rows" . PHP_EOL;
    }
}

// Check test data if loaded
if ($loadTestData || $environment === 'development' || $environment === 'testing') {
    $test_tables = [
        'users' => 'Test users',
        'books' => 'Test books'
    ];
    
    foreach ($test_tables as $table => $description) {
        $result = $mysqli->query("SELECT COUNT(*) as count FROM $table");
        if ($result) {
            $row = $result->fetch_assoc();
            echo "  $description: {$row['count']} rows" . PHP_EOL;
        }
    }
}

$mysqli->close();
echo PHP_EOL . "Database data loading completed!" . PHP_EOL;