<?php

/**
 * Data Export API Endpoint
 * 
 * Secure export of user's vector data with proper access control
 * 
 * POST /api/data-export
 * 
 * Request Body:
 * {
 *   "export_type": "embeddings|search_history|data_summary",
 *   "format": "json|csv",
 *   "book_ids": [1, 2, 3], // optional
 *   "date_range": {
 *     "start": "2024-01-01",
 *     "end": "2024-12-31"
 *   }
 * }
 * 
 * Response:
 * {
 *   "success": true,
 *   "data": {
 *     "export_id": "uuid",
 *     "download_url": "/api/download-export/uuid",
 *     "expires_at": "2024-01-02T00:00:00Z"
 *   }
 * }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON input');
    }
    
    // Authenticate user using proper auth middleware
    $userId = JWTAuth::requireAuth();
    
    // Initialize access control for resource validation
    $accessControl = new ResourceAccessControl();
    
    // Apply strict rate limiting for exports
    $accessControl->checkRateLimit($userId, 'data_export', 10); // 10 exports per hour
    
    // Validate export parameters
    $exportType = $input['export_type'] ?? '';
    $format = $input['format'] ?? 'json';
    $bookIds = $input['book_ids'] ?? [];
    $dateRange = $input['date_range'] ?? [];
    
    // Validate export type
    $validExportTypes = ['embeddings', 'search_history', 'data_summary'];
    if (!in_array($exportType, $validExportTypes)) {
        throw new Exception('Invalid export_type. Must be: ' . implode(', ', $validExportTypes));
    }
    
    // Validate format
    if (!in_array($format, ['json', 'csv'])) {
        throw new Exception('Invalid format. Must be: json or csv');
    }
    
    // Validate book access if specified
    if (!empty($bookIds)) {
        $accessibleBooks = $accessControl->getAccessibleBooks($userId, $bookIds);
        if (count($accessibleBooks) !== count($bookIds)) {
            throw new Exception('Access denied to one or more specified books');
        }
        $bookIds = $accessibleBooks;
    }
    
    // Validate date range
    $startDate = null;
    $endDate = null;
    if (!empty($dateRange['start'])) {
        $startDate = date('Y-m-d', strtotime($dateRange['start']));
        if (!$startDate) {
            throw new Exception('Invalid start date format');
        }
    }
    if (!empty($dateRange['end'])) {
        $endDate = date('Y-m-d', strtotime($dateRange['end']));
        if (!$endDate) {
            throw new Exception('Invalid end date format');
        }
    }
    
    // Check export permissions
    if (!$accessControl->canExportData($userId, $exportType, $bookIds)) {
        throw new Exception('Data export permission denied');
    }
    
    // Generate export
    $exportData = generateExportData($userId, $exportType, $bookIds, $startDate, $endDate, $format);
    
    // Create export record and file
    $exportId = createExportRecord($userId, $exportType, $format, $exportData);
    
    // Log export activity
    $accessControl->logSecurityEvent($userId, 'data_export_created', [
        'export_type' => $exportType,
        'format' => $format,
        'book_count' => count($bookIds),
        'export_id' => $exportId
    ]);
    
    // Return export info
    echo json_encode([
        'success' => true,
        'data' => [
            'export_id' => $exportId,
            'export_type' => $exportType,
            'format' => $format,
            'download_url' => "/api/download-export/$exportId",
            'expires_at' => date('c', strtotime('+24 hours')),
            'size_bytes' => strlen($exportData),
            'created_at' => date('c')
        ]
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Data Export Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'execution_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
    ]);
}

/**
 * Generate export data based on type and parameters
 */
function generateExportData(int $userId, string $exportType, array $bookIds, ?string $startDate, ?string $endDate, string $format): string
{
    $db = getDbConnection();
    
    switch ($exportType) {
        case 'embeddings':
            return exportEmbeddings($db, $userId, $bookIds, $format);
            
        case 'search_history':
            return exportSearchHistory($db, $userId, $startDate, $endDate, $format);
            
        case 'data_summary':
            return exportDataSummary($db, $userId, $format);
            
        default:
            throw new Exception('Unknown export type');
    }
}

/**
 * Export embeddings data
 */
function exportEmbeddings(PDO $db, int $userId, array $bookIds, string $format): string
{
    // Build query for book chunk embeddings
    $sql = "
        SELECT 
            bce.book_id,
            b.title as book_title,
            b.author,
            bce.chapter_id,
            bce.chunk_index,
            bce.text_content,
            bce.word_count,
            bce.embedding_hash,
            bce.created_at
        FROM book_chunk_embeddings bce
        INNER JOIN books b ON bce.book_id = b.id
        INNER JOIN user_book_access ub ON b.id = ub.book_id
        WHERE ub.user_id = ? AND b.is_deleted = 0
    ";
    $params = [$userId];
    
    if (!empty($bookIds)) {
        $placeholders = str_repeat('?,', count($bookIds) - 1) . '?';
        $sql .= " AND bce.book_id IN ($placeholders)";
        $params = array_merge($params, $bookIds);
    }
    
    $sql .= " ORDER BY bce.book_id, bce.chapter_id, bce.chunk_index";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $bookEmbeddings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get note embeddings
    $stmt = $db->prepare("
        SELECT 
            ne.note_id,
            n.title as note_title,
            ne.text_content,
            ne.word_count,
            ne.embedding_hash,
            ne.created_at
        FROM note_embeddings ne
        INNER JOIN notes n ON ne.note_id = n.id
        WHERE ne.user_id = ? AND n.is_deleted = 0
        ORDER BY ne.created_at
    ");
    $stmt->execute([$userId]);
    $noteEmbeddings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $exportData = [
        'export_info' => [
            'user_id' => $userId,
            'export_type' => 'embeddings',
            'exported_at' => date('c'),
            'book_count' => count(array_unique(array_column($bookEmbeddings, 'book_id'))),
            'chunk_count' => count($bookEmbeddings),
            'note_count' => count($noteEmbeddings)
        ],
        'book_embeddings' => $bookEmbeddings,
        'note_embeddings' => $noteEmbeddings
    ];
    
    return $format === 'json' ? json_encode($exportData, JSON_PRETTY_PRINT) : convertToCSV($exportData);
}

/**
 * Export search history
 */
function exportSearchHistory(PDO $db, int $userId, ?string $startDate, ?string $endDate, string $format): string
{
    $sql = "
        SELECT 
            query_text,
            search_type,
            result_count,
            execution_time_ms,
            created_at
        FROM vector_search_logs
        WHERE user_id = ?
    ";
    $params = [$userId];
    
    if ($startDate) {
        $sql .= " AND DATE(created_at) >= ?";
        $params[] = $startDate;
    }
    
    if ($endDate) {
        $sql .= " AND DATE(created_at) <= ?";
        $params[] = $endDate;
    }
    
    $sql .= " ORDER BY created_at DESC";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $searchHistory = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $exportData = [
        'export_info' => [
            'user_id' => $userId,
            'export_type' => 'search_history',
            'exported_at' => date('c'),
            'date_range' => [
                'start' => $startDate,
                'end' => $endDate
            ],
            'search_count' => count($searchHistory)
        ],
        'search_history' => $searchHistory
    ];
    
    return $format === 'json' ? json_encode($exportData, JSON_PRETTY_PRINT) : convertToCSV($exportData);
}

/**
 * Export data summary
 */
function exportDataSummary(PDO $db, int $userId, string $format): string
{
    $accessControl = new ResourceAccessControl();
    $summary = $accessControl->getDataAccessSummary($userId);
    
    return $format === 'json' ? json_encode($summary, JSON_PRETTY_PRINT) : convertToCSV($summary);
}

/**
 * Convert data to CSV format (simplified)
 */
function convertToCSV(array $data): string
{
    // This is a simplified CSV conversion
    // In production, you'd want a more robust CSV library
    return "CSV export not fully implemented. Use JSON format.";
}

/**
 * Create export record and store file
 */
function createExportRecord(int $userId, string $exportType, string $format, string $data): string
{
    $db = getDbConnection();
    $exportId = bin2hex(random_bytes(16));
    
    // Store export metadata
    $stmt = $db->prepare("
        INSERT INTO data_exports (
            export_id, user_id, export_type, format, 
            file_size, status, expires_at, created_at
        ) VALUES (?, ?, ?, ?, ?, 'ready', DATE_ADD(NOW(), INTERVAL 24 HOUR), NOW())
    ");
    $stmt->execute([$exportId, $userId, $exportType, $format, strlen($data)]);
    
    // Store export data (in production, use file storage)
    $stmt = $db->prepare("
        INSERT INTO data_export_files (export_id, file_content, created_at)
        VALUES (?, ?, NOW())
    ");
    $stmt->execute([$exportId, $data]);
    
    return $exportId;
}