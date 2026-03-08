<?php
/**
 * Knowledge Graph Chunks API
 * Retrieves chunk text content from chat microservice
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

$chunkIds = $requestData['chunk_ids'] ?? [];

if (empty($chunkIds) || !is_array($chunkIds)) {
    sendJsonResponse([
        'success' => false,
        'message' => 'chunk_ids array is required'
    ], 400);
}

flog(LEVEL_INFO, "Fetching chunks for user {$userId}: " . implode(', ', $chunkIds), 'api');

try {
    // Fetch chunks from AI service via direct curl
    flog(LEVEL_DEBUG, "Calling AI service to fetch " . count($chunkIds) . " chunks", 'api');

    // Build list of chunk requests for AI service
    // Each chunk_id is in format "book_{book_id}_chunk_{chunk_index}"
    $chunks = [];
    foreach ($chunkIds as $chunkId) {
        // Parse chunk ID format: book_{book_id}_chunk_{chunk_index}
        if (preg_match('/^book_(\d+)_chunk_(\d+)$/', $chunkId, $matches)) {
            $bookId = $matches[1];
            $chunkIndex = $matches[2];

            $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/book-chunk/' . $bookId . '/' . $chunkIndex;

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            curl_close($ch);

            if ($error) {
                flog(LEVEL_ERROR, "Failed to fetch chunk {$chunkId}: {$error}", 'api');
                continue;
            }

            if ($httpCode === 200 && $response) {
                $chunkData = json_decode($response, true);
                if ($chunkData) {
                    $chunks[] = $chunkData;
                }
            } else {
                flog(LEVEL_WARNING, "AI service returned HTTP {$httpCode} for chunk {$chunkId}", 'api');
            }
        }
    }

    flog(LEVEL_DEBUG, "Successfully fetched " . count($chunks) . " chunks from chat microservice", 'api');

    // Enrich chunks with book metadata
    $pdo = getDbConnection();
    $bookCache = [];

    foreach ($chunks as &$chunk) {
        $bookId = $chunk['book_id'] ?? null;

        if ($bookId && !isset($bookCache[$bookId])) {
            // Fetch book info from database with user access check
            $stmt = $pdo->prepare("
                SELECT b.id, b.title, b.author, b.cover_image
                FROM books b
                INNER JOIN user_book_access uba ON b.id = uba.book_id
                WHERE b.id = :book_id AND uba.user_id = :user_id AND uba.deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute([
                ':book_id' => $bookId,
                ':user_id' => $userId
            ]);
            $bookInfo = $stmt->fetch(PDO::FETCH_ASSOC);

            $bookCache[$bookId] = $bookInfo ?: [
                'title' => 'Unknown Book',
                'author' => 'Unknown Author'
            ];

            flog(LEVEL_DEBUG, "Fetched book info for book_id {$bookId}: " . ($bookInfo ? $bookInfo['title'] : 'not found'), 'api');
        }

        // Add book metadata to chunk
        if ($bookId && isset($bookCache[$bookId])) {
            $chunk['book_title'] = $bookCache[$bookId]['title'];
            $chunk['author'] = $bookCache[$bookId]['author'];
            $chunk['cover_image'] = $bookCache[$bookId]['cover_image'] ?? null;

            // Try to find chapter information from highlights that match this chunk
            // Use the chunk content to find a matching highlight
            $chunkId = $chunk['id'] ?? null;
            if ($chunkId) {
                // Search for highlights that might correspond to this chunk
                $searchText = substr($chunk['content'] ?? '', 0, 100); // First 100 chars
                if (!empty($searchText)) {
                    $stmt = $pdo->prepare("
                        SELECT chapter_number, page_number
                        FROM highlights
                        WHERE book_id = :book_id
                        AND user_id = :user_id
                        AND selected_text LIKE :search_text
                        LIMIT 1
                    ");
                    $stmt->execute([
                        ':book_id' => $bookId,
                        ':user_id' => $userId,
                        ':search_text' => '%' . substr($searchText, 20, 50) . '%' // Use middle portion
                    ]);
                    $highlightInfo = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($highlightInfo) {
                        $chunk['chapter_number'] = $highlightInfo['chapter_number'];
                        $chunk['page_number'] = $highlightInfo['page_number'];
                    }
                }
            }
        }
    }
    unset($chunk); // Break reference

    // Return chunks
    sendJsonResponse([
        'success' => true,
        'data' => $chunks
    ]);

} catch (\Exception $e) {
    flog(LEVEL_ERROR, 'Unexpected error fetching chunks: ' . $e->getMessage(), 'api');
    sendJsonResponse([
        'success' => false,
        'message' => 'Internal server error',
        'error' => IS_DEVELOPMENT ? $e->getMessage() : null
    ], 500);
}