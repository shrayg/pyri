<?php
/**
 * Knowledge Graph Highlights API
 * Retrieves highlight details including text, notes, and book metadata
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

// Response helper function
function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

// Get request data
$requestMethod = $_SERVER['REQUEST_METHOD'];
$requestData = [];

if ($requestMethod === 'POST') {
    $requestData = json_decode(file_get_contents('php://input'), true);
} else {
    $requestData = $_GET;
}

$highlightIds = $requestData['highlight_ids'] ?? [];

if (empty($highlightIds) || !is_array($highlightIds)) {
    sendJsonResponse([
        'success' => false,
        'message' => 'highlight_ids array is required'
    ], 400);
}

// Flatten nested arrays (in case of [[84099]] instead of [84099])
$highlightIds = array_merge(...array_map(function($id) {
    return is_array($id) ? $id : [$id];
}, $highlightIds));

// Ensure all IDs are integers
$highlightIds = array_map('intval', array_filter($highlightIds, 'is_numeric'));

if (empty($highlightIds)) {
    sendJsonResponse([
        'success' => false,
        'message' => 'Valid highlight_ids are required'
    ], 400);
}

flog(LEVEL_INFO, "Fetching highlights for user {$userId}: " . implode(', ', $highlightIds), 'api');

try {
    $pdo = getDbConnection();

    // Prepare placeholders for IN clause
    $placeholders = implode(',', array_fill(0, count($highlightIds), '?'));

    // Fetch highlights with book info and associated notes
    // Use GROUP BY to prevent duplicates when multiple notes exist for a highlight
    $stmt = $pdo->prepare("
        SELECT
            h.id,
            h.book_id,
            h.selected_text,
            h.highlight_color,
            h.chapter_number,
            h.page_number,
            h.created_at,
            b.title as book_title,
            b.author,
            b.cover_image,
            MAX(un.note_text) as note_text,
            MAX(un.id) as note_id,
            MAX(un.created_at) as note_created_at
        FROM highlights h
        INNER JOIN books b ON h.book_id = b.id
        INNER JOIN user_book_access uba ON b.id = uba.book_id
        LEFT JOIN user_notes un ON h.id = un.highlight_id AND un.user_id = h.user_id
        WHERE h.id IN ($placeholders)
          AND h.user_id = ?
          AND uba.user_id = ?
        GROUP BY h.id, h.book_id, h.selected_text, h.highlight_color,
                 h.chapter_number, h.page_number, h.created_at,
                 b.title, b.author, b.cover_image
    ");

    // Bind parameters: highlight IDs + userId twice (for h.user_id and uba.user_id)
    $params = array_merge($highlightIds, [$userId, $userId]);
    $stmt->execute($params);

    $highlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

    flog(LEVEL_DEBUG, "Successfully fetched " . count($highlights) . " highlights from database", 'api');

    // Return highlights
    sendJsonResponse([
        'success' => true,
        'data' => $highlights
    ]);

} catch (\Exception $e) {
    flog(LEVEL_ERROR, 'Unexpected error fetching highlights: ' . $e->getMessage(), 'api');
    sendJsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'error' => IS_DEVELOPMENT ? $e->getMessage() : null
    ], 500);
}