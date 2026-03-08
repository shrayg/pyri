<?php
/**
 * Admin Queue Metrics API
 *
 * Provides queue performance metrics, job statistics, and monitoring data
 * for admin dashboard.
 *
 * Actions:
 * - dashboard: Get comprehensive dashboard summary
 * - job_history: Get detailed job event history
 * - circuit_status: Get circuit breaker status details
 * - performance_trends: Get performance trends over time
 */

require_once(__DIR__ . '/../config/config.inc.php');
require_once(__DIR__ . '/shared/db.inc.php');
require_once(__DIR__ . '/shared/http-methods.inc.php');
require_once(__DIR__ . '/../components/QueueMetrics.php');
require_once(__DIR__ . '/../components/CircuitBreaker.php');

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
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

// Initialize QueueMetrics component
$queueMetrics = new QueueMetrics($db);

// Handle different actions via query parameter
$action = $_GET['action'] ?? 'dashboard';

try {
    switch ($action) {
        case 'dashboard':
            // Get comprehensive dashboard summary
            $period = $_GET['period'] ?? '24h';

            // Validate period parameter
            $validPeriods = ['1h', '6h', '24h', '7d', '30d'];
            if (!in_array($period, $validPeriods)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid period parameter']);
                exit;
            }

            $data = $queueMetrics->getDashboardSummary($period);

            echo json_encode([
                'success' => true,
                'data' => $data,
                'period' => $period
            ]);
            break;

        case 'job_history':
            // Get detailed job event history
            $jobType = $_GET['job_type'] ?? null;
            $eventType = $_GET['event_type'] ?? null;
            $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;

            // Validate limit
            if ($limit < 1 || $limit > 1000) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Limit must be between 1 and 1000']);
                exit;
            }

            // Build query
            $query = "
                SELECT
                    job_id,
                    job_type,
                    priority,
                    event_type,
                    retry_count,
                    max_retries,
                    processing_time_ms,
                    error_classification,
                    error_message,
                    circuit_breaker_state,
                    created_at
                FROM queue_job_events
                WHERE 1=1
            ";

            $params = [];

            if ($jobType) {
                $query .= " AND job_type = ?";
                $params[] = $jobType;
            }

            if ($eventType) {
                $query .= " AND event_type = ?";
                $params[] = $eventType;
            }

            $query .= " ORDER BY created_at DESC LIMIT ?";
            $params[] = $limit;

            $stmt = $db->prepare($query);
            $stmt->execute($params);
            $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'events' => $events,
                    'count' => count($events),
                    'filters' => [
                        'job_type' => $jobType,
                        'event_type' => $eventType,
                        'limit' => $limit
                    ]
                ]
            ]);
            break;

        case 'circuit_status':
            // Get circuit breaker status details
            $serviceName = $_GET['service_name'] ?? 'chat_microservice';

            $circuitBreaker = new CircuitBreaker($db, $serviceName);
            $status = $circuitBreaker->getStatus();

            // Get recent circuit breaker events
            $stmt = $db->prepare("
                SELECT
                    previous_state,
                    new_state,
                    failure_count,
                    reason,
                    created_at
                FROM circuit_breaker_events
                WHERE service_name = ?
                ORDER BY created_at DESC
                LIMIT 20
            ");
            $stmt->execute([$serviceName]);
            $events = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'success' => true,
                'data' => [
                    'status' => $status,
                    'recent_events' => $events
                ]
            ]);
            break;

        case 'performance_trends':
            // Get performance trends over time
            $period = $_GET['period'] ?? '24h';

            // Map period to hours
            $periodMap = [
                '1h' => 1,
                '6h' => 6,
                '24h' => 24,
                '7d' => 168,
                '30d' => 720
            ];

            $hours = $periodMap[$period] ?? 24;
            $cutoffTime = date('Y-m-d H:00:00', strtotime("-{$hours} hours"));

            // Get hourly metrics for trends
            $stmt = $db->prepare("
                SELECT
                    DATE_FORMAT(metric_hour, '%Y-%m-%d %H:00:00') as hour,
                    job_type,
                    SUM(jobs_completed) as completed,
                    SUM(jobs_failed) as failed,
                    AVG(avg_processing_time_ms) as avg_processing_time,
                    AVG(avg_retry_count) as avg_retry_count
                FROM queue_metrics_hourly
                WHERE metric_hour >= ?
                GROUP BY DATE_FORMAT(metric_hour, '%Y-%m-%d %H:00:00'), job_type
                ORDER BY hour ASC
            ");
            $stmt->execute([$cutoffTime]);
            $trends = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Group by hour
            $trendsByHour = [];
            foreach ($trends as $trend) {
                $hour = $trend['hour'];
                if (!isset($trendsByHour[$hour])) {
                    $trendsByHour[$hour] = [
                        'hour' => $hour,
                        'by_job_type' => []
                    ];
                }
                $trendsByHour[$hour]['by_job_type'][] = [
                    'job_type' => $trend['job_type'],
                    'completed' => (int)$trend['completed'],
                    'failed' => (int)$trend['failed'],
                    'avg_processing_time' => (float)$trend['avg_processing_time'],
                    'avg_retry_count' => (float)$trend['avg_retry_count']
                ];
            }

            echo json_encode([
                'success' => true,
                'data' => [
                    'trends' => array_values($trendsByHour),
                    'period' => $period
                ]
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action parameter']);
            exit;
    }
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Error in admin queue metrics API: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'An error occurred while fetching metrics data'
    ]);
}
