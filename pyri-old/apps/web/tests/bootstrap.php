<?php
/**
 * PHPUnit Bootstrap for Pyri Tests
 * 
 * Sets up the testing environment, loads dependencies,
 * and configures test-specific settings.
 */

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load Pyri configuration
require_once __DIR__ . '/../config/config.inc.php';

// PKG components removed - tests need to be refactored to use Persona API
// require_once __DIR__ . '/../components/pkg/interfaces/PersonalKnowledgeGraphInterface.php';
// require_once __DIR__ . '/../components/pkg/interfaces/IntentPlannerInterface.php';
// require_once __DIR__ . '/../components/pkg/interfaces/PKGFactoryInterface.php';
// require_once __DIR__ . '/../components/pkg/interfaces/MasteryTrackerInterface.php';
// require_once __DIR__ . '/../components/pkg/IntentPlanner.php';
// require_once __DIR__ . '/../components/pkg/PKGFactory.php';
// require_once __DIR__ . '/../components/pkg/MySQLPersonalKnowledgeGraph.php';
// require_once __DIR__ . '/../components/pkg/MemoryPersonalKnowledgeGraph.php';

// Load AI classes for testing
// require_once __DIR__ . '/../components/ai/ConfigurableAgent.php'; // File removed - commented out for tests

// Set testing flag
define('TESTING', true);

// Create test reports directory if it doesn't exist
$reportsDir = __DIR__ . '/reports';
if (!is_dir($reportsDir)) {
    mkdir($reportsDir, 0755, true);
}

// Override some settings for testing
if (function_exists('ini_set')) {
    ini_set('memory_limit', '512M');
    ini_set('max_execution_time', '300'); // 5 minutes for tests
}

// Set up test database connection if needed
// (Tests should use the same database but with test_ prefixed tables or separate test DB)

// Custom assertion helpers
if (!function_exists('assertStringContainsStringIgnoringCase')) {
    /**
     * Helper function for case-insensitive string contains assertion
     */
    function assertStringContainsStringIgnoringCase(string $needle, string $haystack, string $message = ''): bool
    {
        return stripos($haystack, $needle) !== false;
    }
}

// Test data cleanup function
function cleanupTestData(int $testUserId): void
{
    try {
        require_once __DIR__ . '/../api/shared/db.inc.php';
        
        // Clean up test conversations
        sqlQuery(
            "DELETE FROM conversation_messages WHERE conversation_id IN 
             (SELECT id FROM conversations WHERE user_id = ? AND conversation_key LIKE 'test_%')",
            'i',
            [$testUserId]
        );
        
        sqlQuery(
            "DELETE FROM conversations WHERE user_id = ? AND conversation_key LIKE 'test_%'",
            'i', 
            [$testUserId]
        );
        
    } catch (Exception $e) {
        // Ignore cleanup errors in bootstrap
        flog(LEVEL_WARNING, "Test cleanup error: " . $e->getMessage(), 'test');
    }
}

// Clean up any existing test data on startup
for ($i = 998; $i <= 1005; $i++) {
    cleanupTestData($i);
}

// Status output suppressed — PHPUnit's @runTestsInSeparateProcesses captures
// all child process output (including STDERR) and treats it as test errors.