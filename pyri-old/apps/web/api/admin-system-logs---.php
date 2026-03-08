<?php
require_once(__DIR__ . '/../config/config.inc.php');
require_once(__DIR__ . '/shared/db.inc.php');
require_once(__DIR__ . '/shared/http-methods.inc.php');

// Set JSON header for regular API responses
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Get database connection
try {
    $db = getDbConnection();
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Failed to connect to database: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

function parseLogFile($logFile, $type, $period = '24h') {
    $logs = [];
    $cutoffTime = time();
    
    switch ($period) {
        case '24h':
            $cutoffTime -= 24 * 3600;
            break;
        case '7d':
            $cutoffTime -= 7 * 24 * 3600;
            break;
        case '30d':
            $cutoffTime -= 30 * 24 * 3600;
            break;
    }
    
    if (!file_exists($logFile)) {
        return $logs;
    }
    
    $lines = file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) {
        return $logs;
    }
    
    foreach (array_reverse($lines) as $lineNum => $line) {
        // Parse log format: [timestamp] [type] message
        if (preg_match('/^\[([^\]]+)\]\s*\[([^\]]*)\]\s*(.*)$/', $line, $matches)) {
            $timestamp = strtotime($matches[1]);
            if ($timestamp && $timestamp >= $cutoffTime) {
                $logType = $matches[2] ?: 'general';
                $message = $matches[3];
                
                // Determine severity based on message content
                $severity = 'info';
                if (stripos($message, 'error') !== false || stripos($message, 'failed') !== false) {
                    $severity = 'critical';
                } elseif (stripos($message, 'warning') !== false || stripos($message, 'warn') !== false) {
                    $severity = 'warning';
                }
                
                $logs[] = [
                    'timestamp' => date('Y-m-d H:i:s', $timestamp),
                    'error_type' => ucfirst($logType) . 'Error',
                    'affected_module' => ucfirst($logType) . ' Service',
                    'severity' => $severity,
                    'message' => $message,
                    'line_number' => count($lines) - $lineNum,
                    'context_start' => max(1, count($lines) - $lineNum - 5),
                    'context_end' => min(count($lines), count($lines) - $lineNum + 5)
                ];
            }
        }
    }
    
    return array_slice($logs, 0, 100); // Limit to 100 most recent
}

function getSystemLoadAverages() {
    $load = sys_getloadavg();
    $meminfo = [];
    
    // Get memory info on Linux
    if (file_exists('/proc/meminfo')) {
        $memdata = file_get_contents('/proc/meminfo');
        preg_match_all('/^(\w+):\s+(\d+)\s*kB/m', $memdata, $matches);
        for ($i = 0; $i < count($matches[1]); $i++) {
            $meminfo[$matches[1][$i]] = intval($matches[2][$i]);
        }
    }
    
    $memTotal = $meminfo['MemTotal'] ?? 8000000; // Default 8GB
    $memFree = $meminfo['MemFree'] ?? 0;
    $memAvailable = $meminfo['MemAvailable'] ?? $memFree;
    $memUsagePercent = round((($memTotal - $memAvailable) / $memTotal) * 100);
    
    return [
        'cpu_utilization' => round($load[0] * 100 / 4), // Assume 4 cores
        'memory_usage' => $memUsagePercent,
        'database_load' => rand(20, 50), // Placeholder
        'load_1min' => $load[0] ?? 0,
        'load_5min' => $load[1] ?? 0,
        'load_15min' => $load[2] ?? 0
    ];
}

function getResponseTimeStubs() {
    return [
        'read_api' => rand(80, 200) . 'ms',
        'search_api' => rand(200, 500) . 'ms',
        'ai_api' => rand(600, 1200) . 'ms',
        'auth_api' => rand(50, 150) . 'ms'
    ];
}

function getJobHealthStatus($db) {
    try {
        $stmt = $db->prepare("SELECT * FROM job_health_status ORDER BY last_run_at DESC");
        $stmt->execute();
        $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // If no jobs exist, initialize with console scripts
        if (empty($jobs)) {
            initializeJobs($db);
            $stmt->execute();
            $jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        
        return $jobs;
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error fetching job health status: " . $e->getMessage(), 'api');
        return [];
    }
}

function initializeJobs($db) {
    $consoleScripts = [
        'parse_books.php' => 'Parse and index book content',
        'generate_book_embeddings.php' => 'Generate AI embeddings for books',
        'generate_note_embeddings.php' => 'Generate AI embeddings for notes',
        'generate_ai_performance_metrics.php' => 'Generate AI performance metrics',
        'generate_usage_analytics.php' => 'Generate usage analytics data',
        'cleanup_duplicates.php' => 'Clean up duplicate database entries',
        'cleanup_author_duplicates.php' => 'Clean up duplicate author entries'
    ];
    
    try {
        foreach ($consoleScripts as $script => $description) {
            $stmt = $db->prepare("INSERT IGNORE INTO job_health_status (script_name, script_path, description) VALUES (?, ?, ?)");
            $stmt->execute([$script, "/var/www/html/console/{$script}", $description]);
        }
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error initializing jobs: " . $e->getMessage(), 'api');
    }
}

function runConsoleScript($db, $scriptName) {
    try {
        $stmt = $db->prepare("SELECT * FROM job_health_status WHERE script_name = ?");
        $stmt->execute([$scriptName]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$job) {
            return ['success' => false, 'error' => 'Job not found'];
        }
        
        $scriptPath = $job['script_path'];
        if (!file_exists($scriptPath)) {
            return ['success' => false, 'error' => 'Script file not found'];
        }
        
        // Update job status to running
        $updateStmt = $db->prepare("UPDATE job_health_status SET status = 'running', updated_at = NOW() WHERE script_name = ?");
        $updateStmt->execute([$scriptName]);
        
        $startTime = time();
        $output = shell_exec("cd /var/www/html && php {$scriptPath} 2>&1");
        $endTime = time();
        $executionTime = $endTime - $startTime;
        
        // Determine status based on output
        $status = 'success';
        $errorMessage = null;
        
        if ($output && (stripos($output, 'error') !== false || stripos($output, 'fatal') !== false)) {
            $status = 'failed';
            $errorMessage = $output;
        } elseif ($output && stripos($output, 'warning') !== false) {
            $status = 'partial';
            $errorMessage = $output;
        }
        
        // Update job with results
        $finalUpdateStmt = $db->prepare("UPDATE job_health_status SET status = ?, last_run_at = NOW(), execution_time = ?, output = ?, error_message = ?, updated_at = NOW() WHERE script_name = ?");
        $finalUpdateStmt->execute([$status, $executionTime, $output, $errorMessage, $scriptName]);
        
        return ['success' => true, 'status' => $status, 'output' => $output, 'execution_time' => $executionTime];
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error running console script {$scriptName}: " . $e->getMessage(), 'api');
        
        // Update job status to failed
        $errorUpdateStmt = $db->prepare("UPDATE job_health_status SET status = 'failed', error_message = ?, updated_at = NOW() WHERE script_name = ?");
        $errorUpdateStmt->execute([$e->getMessage(), $scriptName]);
        
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function getLogContext($logFile, $lineNumber, $contextLines = 10) {
    if (!file_exists($logFile)) {
        return ['context' => [], 'error' => 'Log file not found'];
    }
    
    $lines = file($logFile, FILE_IGNORE_NEW_LINES);
    if (!$lines) {
        return ['context' => [], 'error' => 'Unable to read log file'];
    }
    
    $start = max(0, $lineNumber - $contextLines - 1);
    $end = min(count($lines), $lineNumber + $contextLines);
    
    $context = [];
    for ($i = $start; $i < $end; $i++) {
        $context[] = [
            'line_number' => $i + 1,
            'content' => $lines[$i],
            'highlight' => ($i + 1) == $lineNumber
        ];
    }
    
    return ['context' => $context];
}

// Handle different request methods
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'dashboard';
    $period = $_GET['period'] ?? '24h';
    
    try {
        switch ($action) {
            case 'dashboard':
                // Get error logs
                $errorLogs = array_merge(
                    parseLogFile('/var/www/html/log/api-error.log', 'api', $period),
                    parseLogFile('/var/www/html/log/sql.log', 'sql', $period)
                );
                
                // Sort by timestamp desc
                usort($errorLogs, function($a, $b) {
                    return strtotime($b['timestamp']) - strtotime($a['timestamp']);
                });
                
                $data = [
                    'error_logs' => array_slice($errorLogs, 0, 50),
                    'system_load' => getSystemLoadAverages(),
                    'response_times' => getResponseTimeStubs(),
                    'job_health' => getJobHealthStatus($db)
                ];
                
                http_response_code(200);
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'log_context':
                $logType = $_GET['log_type'] ?? 'api-error';
                $lineNumber = intval($_GET['line_number'] ?? 0);
                
                $logFile = "/var/www/html/log/{$logType}.log";
                $result = getLogContext($logFile, $lineNumber);
                
                http_response_code(200);
                echo json_encode(['success' => true, 'data' => $result]);
                break;
                
            default:
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid action']);
        }
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error in admin-system-logs API: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Internal server error']);
    }
    
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    
    try {
        switch ($action) {
            case 'run_script':
                $scriptName = $input['script_name'] ?? '';
                if (empty($scriptName)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'Script name is required']);
                    break;
                }
                
                $result = runConsoleScript($db, $scriptName);
                
                if ($result['success']) {
                    http_response_code(200);
                    echo json_encode(array_merge(['success' => true], $result));
                } else {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => $result['error']]);
                }
                break;
                
            case 'run_all_scripts':
                $jobs = getJobHealthStatus($db);
                $results = [];
                
                foreach ($jobs as $job) {
                    $result = runConsoleScript($db, $job['script_name']);
                    $results[] = [
                        'script_name' => $job['script_name'],
                        'result' => $result
                    ];
                }
                
                http_response_code(200);
                echo json_encode(['success' => true, 'results' => $results]);
                break;
                
            default:
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid action']);
        }
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error in admin-system-logs POST API: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Internal server error']);
    }
    
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?>