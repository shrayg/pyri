<?php

/**
 * Security Monitoring API Endpoint
 * 
 * Provides security insights and monitoring for administrators
 * 
 * GET /api/security-monitor
 * 
 * Query Parameters:
 *   - user_id: Filter by specific user (optional)
 *   - event_type: Filter by event type (optional)
 *   - hours: Look back hours (default: 24)
 *   - limit: Result limit (default: 100)
 * 
 * Response:
 * {
 *   "success": true,
 *   "data": {
 *     "security_summary": {...},
 *     "recent_events": [...],
 *     "anomalies": [...]
 *   }
 * }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/../components/auth/ResourceAccessControl.php';

$start_time = microtime(true);

try {
    // Authenticate user using proper auth middleware
    $userId = JWTAuth::requireAuth();
    
    // Initialize access control for resource validation
    $accessControl = new ResourceAccessControl();
    
    // Apply rate limiting
    $accessControl->checkRateLimit($userId, 'security_monitor', 50); // 50 requests per hour
    
    // Parse parameters
    $filterUserId = isset($_GET['filter_user_id']) ? intval($_GET['filter_user_id']) : null;
    $eventType = $_GET['event_type'] ?? null;
    $lookbackHours = max(1, min(168, intval($_GET['hours'] ?? 24))); // 1 hour to 1 week
    $limit = max(1, min(1000, intval($_GET['limit'] ?? 100)));
    
    $db = getDbConnection();
    
    // Get security summary
    $securitySummary = getSecuritySummary($db, $lookbackHours, $filterUserId);
    
    // Get recent security events
    $recentEvents = getRecentSecurityEvents($db, $lookbackHours, $filterUserId, $eventType, $limit);
    
    // Detect anomalies
    $anomalies = detectSecurityAnomalies($db, $lookbackHours, $filterUserId);
    
    // Get rate limit violations
    $rateLimitViolations = getRateLimitViolations($db, $lookbackHours, $filterUserId);
    
    // Log monitoring access
    $accessControl->logSecurityEvent($userId, 'security_monitoring_accessed', [
        'lookback_hours' => $lookbackHours,
        'filter_user_id' => $filterUserId,
        'event_type' => $eventType
    ]);
    
    echo json_encode([
        'success' => true,
        'data' => [
            'monitoring_info' => [
                'monitored_by' => $userId,
                'lookback_hours' => $lookbackHours,
                'filter_user_id' => $filterUserId,
                'event_type_filter' => $eventType,
                'generated_at' => date('c')
            ],
            'security_summary' => $securitySummary,
            'recent_events' => $recentEvents,
            'anomalies' => $anomalies,
            'rate_limit_violations' => $rateLimitViolations,
            'execution_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Security Monitor Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'execution_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
    ]);
}

/**
 * Get security summary statistics
 */
function getSecuritySummary(PDO $db, int $hours, ?int $filterUserId): array
{
    $whereClause = "WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)";
    $params = [$hours];
    
    if ($filterUserId) {
        $whereClause .= " AND user_id = ?";
        $params[] = $filterUserId;
    }
    
    // Event type breakdown
    $stmt = $db->prepare("
        SELECT 
            event_type,
            COUNT(*) as event_count,
            COUNT(DISTINCT user_id) as unique_users,
            COUNT(DISTINCT ip_address) as unique_ips
        FROM security_audit_logs 
        $whereClause
        GROUP BY event_type
        ORDER BY event_count DESC
    ");
    $stmt->execute($params);
    $eventBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Time-based activity
    $stmt = $db->prepare("
        SELECT 
            HOUR(created_at) as hour,
            COUNT(*) as event_count
        FROM security_audit_logs 
        $whereClause
        GROUP BY HOUR(created_at)
        ORDER BY hour
    ");
    $stmt->execute($params);
    $hourlyActivity = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Top users by activity
    $stmt = $db->prepare("
        SELECT 
            user_id,
            COUNT(*) as event_count,
            COUNT(DISTINCT event_type) as unique_event_types,
            MAX(created_at) as last_activity
        FROM security_audit_logs 
        $whereClause
        GROUP BY user_id
        ORDER BY event_count DESC
        LIMIT 10
    ");
    $stmt->execute($params);
    $topUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Total counts
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_events,
            COUNT(DISTINCT user_id) as unique_users,
            COUNT(DISTINCT ip_address) as unique_ips,
            COUNT(DISTINCT event_type) as unique_event_types
        FROM security_audit_logs 
        $whereClause
    ");
    $stmt->execute($params);
    $totals = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return [
        'period_hours' => $hours,
        'totals' => $totals,
        'event_breakdown' => $eventBreakdown,
        'hourly_activity' => $hourlyActivity,
        'top_active_users' => $topUsers
    ];
}

/**
 * Get recent security events
 */
function getRecentSecurityEvents(PDO $db, int $hours, ?int $filterUserId, ?string $eventType, int $limit): array
{
    $whereClause = "WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)";
    $params = [$hours];
    
    if ($filterUserId) {
        $whereClause .= " AND user_id = ?";
        $params[] = $filterUserId;
    }
    
    if ($eventType) {
        $whereClause .= " AND event_type = ?";
        $params[] = $eventType;
    }
    
    $stmt = $db->prepare("
        SELECT 
            user_id,
            event_type,
            event_details,
            ip_address,
            user_agent,
            created_at
        FROM security_audit_logs 
        $whereClause
        ORDER BY created_at DESC
        LIMIT ?
    ");
    $params[] = $limit;
    $stmt->execute($params);
    
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Parse event details JSON
    foreach ($events as &$event) {
        if ($event['event_details']) {
            $event['event_details'] = json_decode($event['event_details'], true);
        }
    }
    
    return $events;
}

/**
 * Detect security anomalies
 */
function detectSecurityAnomalies(PDO $db, int $hours, ?int $filterUserId): array
{
    $anomalies = [];
    
    $whereClause = "WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)";
    $params = [$hours];
    
    if ($filterUserId) {
        $whereClause .= " AND user_id = ?";
        $params[] = $filterUserId;
    }
    
    // Detect unusual activity patterns
    
    // 1. High frequency of failed authentications
    $stmt = $db->prepare("
        SELECT 
            user_id,
            ip_address,
            COUNT(*) as failure_count
        FROM security_audit_logs 
        $whereClause
        AND event_type LIKE '%failed%'
        GROUP BY user_id, ip_address
        HAVING failure_count > 10
        ORDER BY failure_count DESC
    ");
    $stmt->execute($params);
    $authFailures = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($authFailures)) {
        $anomalies[] = [
            'type' => 'high_auth_failures',
            'severity' => 'high',
            'description' => 'High number of authentication failures detected',
            'data' => $authFailures
        ];
    }
    
    // 2. Unusual search patterns (very high volume)
    $stmt = $db->prepare("
        SELECT 
            user_id,
            COUNT(*) as search_count,
            AVG(JSON_EXTRACT(event_details, '$.execution_time_ms')) as avg_execution_time
        FROM security_audit_logs 
        $whereClause
        AND event_type = 'vector_search_performed'
        GROUP BY user_id
        HAVING search_count > 100
        ORDER BY search_count DESC
    ");
    $stmt->execute($params);
    $highVolumeSearches = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($highVolumeSearches)) {
        $anomalies[] = [
            'type' => 'high_search_volume',
            'severity' => 'medium',
            'description' => 'Unusually high search volume detected',
            'data' => $highVolumeSearches
        ];
    }
    
    // 3. Multiple IP addresses for same user
    $stmt = $db->prepare("
        SELECT 
            user_id,
            COUNT(DISTINCT ip_address) as ip_count,
            GROUP_CONCAT(DISTINCT ip_address) as ip_addresses
        FROM security_audit_logs 
        $whereClause
        GROUP BY user_id
        HAVING ip_count > 3
        ORDER BY ip_count DESC
    ");
    $stmt->execute($params);
    $multipleIPs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (!empty($multipleIPs)) {
        $anomalies[] = [
            'type' => 'multiple_ip_addresses',
            'severity' => 'medium',
            'description' => 'User accessing from multiple IP addresses',
            'data' => $multipleIPs
        ];
    }
    
    return $anomalies;
}

/**
 * Get rate limit violations
 */
function getRateLimitViolations(PDO $db, int $hours, ?int $filterUserId): array
{
    $whereClause = "WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? HOUR)";
    $params = [$hours];
    
    if ($filterUserId) {
        $whereClause .= " AND user_id = ?";
        $params[] = $filterUserId;
    }
    
    $stmt = $db->prepare("
        SELECT 
            user_id,
            event_details,
            ip_address,
            created_at
        FROM security_audit_logs 
        $whereClause
        AND event_type = 'rate_limit_exceeded'
        ORDER BY created_at DESC
    ");
    $stmt->execute($params);
    
    $violations = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Parse event details
    foreach ($violations as &$violation) {
        if ($violation['event_details']) {
            $violation['event_details'] = json_decode($violation['event_details'], true);
        }
    }
    
    return $violations;
}