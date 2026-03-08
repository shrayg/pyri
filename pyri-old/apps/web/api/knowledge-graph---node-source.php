<?php
/**
 * Knowledge Graph Node Source API
 * Retrieves detailed source information for graph nodes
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

$nodeId = $requestData['node_id'] ?? '';
$nodeType = $requestData['node_type'] ?? '';

if (empty($nodeId) || empty($nodeType)) {
    sendJsonResponse([
        'success' => false,
        'message' => 'node_id and node_type are required'
    ], 400);
}

try {
    // Fetch node details from lattice service
    getNodeFromLattice($userId, $nodeId);
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Node source retrieval error: ' . $e->getMessage(), 'api');
    sendJsonResponse([
        'success' => false,
        'message' => 'An error occurred while fetching node source',
        'error' => IS_DEVELOPMENT ? $e->getMessage() : null
    ], 500);
}

/**
 * Fetch node details from lattice service using LatticeClient
 *
 * Uses the LatticeClient to fetch a single node directly from the lattice graph.
 */
function getNodeFromLattice($userId, $nodeId)
{
    require_once __DIR__ . '/../components/journey2/LatticeClient.php';

    try {
        flog(LEVEL_DEBUG, "Fetching node '{$nodeId}' from lattice service for user {$userId}", 'api');

        // Create LatticeClient instance
        $latticeClient = new \Pyri\Journey2\LatticeClient();

        // Fetch the specific node
        $node = $latticeClient->getLatticeNode($userId, $nodeId);

        // Handle node not found (null response)
        if ($node === null) {
            flog(LEVEL_DEBUG, "Node not found in lattice service: {$nodeId}", 'api');
            sendJsonResponse([
                'success' => false,
                'message' => 'Node not found in knowledge graph'
            ], 404);
        }

        flog(LEVEL_DEBUG, "Successfully fetched node from lattice service: {$nodeId}", 'api');

        // Return node data from lattice service
        sendJsonResponse([
            'success' => true,
            'data' => $node
        ]);

    } catch (\Exception $e) {
        flog(LEVEL_ERROR, 'Error fetching node from lattice: ' . $e->getMessage(), 'api');
        sendJsonResponse([
            'success' => false,
            'message' => 'Failed to connect to knowledge graph service',
            'error' => IS_DEVELOPMENT ? $e->getMessage() : null
        ], 503);
    }
}

/**
 * Get book source details
 */
function getBookSource($userId, $nodeId)
{
    $pdo = getDbConnection();

    // Extract book ID from node ID (format: book_123)
    $bookId = str_replace('book_', '', $nodeId);

    $stmt = $pdo->prepare("
        SELECT b.id, b.title, b.author, b.cover_image_url, b.description,
               b.total_pages, b.created_at,
               COUNT(DISTINCT h.id) as highlight_count,
               COUNT(DISTINCT n.id) as note_count
        FROM books b JOIN user_book_access uba ON uba.book_id = b.id
        LEFT JOIN highlights h ON h.book_id = b.id AND h.user_id = :user_id
        LEFT JOIN notes n ON n.book_id = b.id AND n.user_id = :user_id
        WHERE b.id = :book_id AND uba.user_id = :user_id
        GROUP BY b.id
    ");

    $stmt->execute([
        'book_id' => $bookId,
        'user_id' => $userId
    ]);

    $book = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$book) {
        sendJsonResponse([
            'success' => false,
            'message' => 'Book not found'
        ], 404);
    }

    // Get related highlights
    $stmt = $pdo->prepare("
        SELECT id, text, chapter_title, page_number, created_at
        FROM highlights
        WHERE book_id = :book_id AND user_id = :user_id
        ORDER BY page_number ASC, created_at DESC
        LIMIT 10
    ");

    $stmt->execute([
        'book_id' => $bookId,
        'user_id' => $userId
    ]);

    $highlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

    sendJsonResponse([
        'success' => true,
        'data' => [
            'node_id' => $nodeId,
            'node_type' => 'book',
            'title' => $book['title'],
            'author' => $book['author'],
            'cover_image' => $book['cover_image_url'],
            'description' => $book['description'],
            'total_pages' => $book['total_pages'],
            'created_at' => $book['created_at'],
            'stats' => [
                'highlights' => intval($book['highlight_count']),
                'notes' => intval($book['note_count'])
            ],
            'related_highlights' => $highlights
        ]
    ]);
}

/**
 * Get highlight source details
 */
function getHighlightSource($userId, $nodeId)
{
    $pdo = getDbConnection();

    // Extract highlight ID from node ID
    $highlightId = str_replace(['highlight_', 'session_'], '', $nodeId);

    $stmt = $pdo->prepare("
        SELECT h.id, h.text, h.chapter_title, h.page_number, h.created_at,
               h.color, h.note as highlight_note,
               b.id as book_id, b.title as book_title, b.author as book_author
        FROM highlights h
        JOIN books b ON b.id = h.book_id
        WHERE h.id = :highlight_id AND h.user_id = :user_id
    ");

    $stmt->execute([
        'highlight_id' => $highlightId,
        'user_id' => $userId
    ]);

    $highlight = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$highlight) {
        sendJsonResponse([
            'success' => false,
            'message' => 'Highlight not found'
        ], 404);
    }

    // Get context (surrounding highlights in same chapter)
    $stmt = $pdo->prepare("
        SELECT id, text, page_number, created_at
        FROM highlights
        WHERE book_id = :book_id AND user_id = :user_id
              AND chapter_title = :chapter_title
              AND id != :highlight_id
        ORDER BY page_number ASC, created_at ASC
        LIMIT 5
    ");

    $stmt->execute([
        'book_id' => $highlight['book_id'],
        'user_id' => $userId,
        'chapter_title' => $highlight['chapter_title'],
        'highlight_id' => $highlightId
    ]);

    $contextHighlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

    sendJsonResponse([
        'success' => true,
        'data' => [
            'node_id' => $nodeId,
            'node_type' => 'highlight',
            'text' => $highlight['text'],
            'chapter' => $highlight['chapter_title'],
            'page' => $highlight['page_number'],
            'color' => $highlight['color'],
            'note' => $highlight['highlight_note'],
            'created_at' => $highlight['created_at'],
            'book' => [
                'id' => $highlight['book_id'],
                'title' => $highlight['book_title'],
                'author' => $highlight['book_author']
            ],
            'context' => $contextHighlights
        ]
    ]);
}

/**
 * Get note source details
 */
function getNoteSource($userId, $nodeId)
{
    $pdo = getDbConnection();

    // Extract note ID from node ID
    $noteId = str_replace('note_', '', $nodeId);

    $stmt = $pdo->prepare("
        SELECT n.id, n.content, n.title, n.created_at, n.updated_at,
               b.id as book_id, b.title as book_title, b.author as book_author
        FROM notes n
        LEFT JOIN books b ON b.id = n.book_id
        WHERE n.id = :note_id AND n.user_id = :user_id
    ");

    $stmt->execute([
        'note_id' => $noteId,
        'user_id' => $userId
    ]);

    $note = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$note) {
        sendJsonResponse([
            'success' => false,
            'message' => 'Note not found'
        ], 404);
    }

    sendJsonResponse([
        'success' => true,
        'data' => [
            'node_id' => $nodeId,
            'node_type' => 'note',
            'title' => $note['title'],
            'content' => $note['content'],
            'created_at' => $note['created_at'],
            'updated_at' => $note['updated_at'],
            'book' => $note['book_id'] ? [
                'id' => $note['book_id'],
                'title' => $note['book_title'],
                'author' => $note['book_author']
            ] : null
        ]
    ]);
}

/**
 * Get topic source details
 */
function getTopicSource($userId, $nodeId)
{
    $pdo = getDbConnection();

    // Extract topic type from node ID (format: topic_concept)
    $topicType = str_replace('topic_', '', $nodeId);

    // Get highlights related to this topic
    $keywords = getTopicKeywords($topicType);

    $placeholders = implode(',', array_fill(0, count($keywords), '?'));

    $stmt = $pdo->prepare("
        SELECT h.id, h.text, h.chapter_title, h.book_id,
               b.title as book_title, b.author as book_author,
               h.created_at
        FROM highlights h
        JOIN books b ON b.id = h.book_id
        WHERE h.user_id = ?
              AND (" . implode(' OR ', array_fill(0, count($keywords), 'LOWER(h.text) LIKE ?')) . ")
        ORDER BY h.created_at DESC
        LIMIT 20
    ");

    $params = [$userId];
    foreach ($keywords as $keyword) {
        $params[] = "%$keyword%";
    }

    $stmt->execute($params);
    $relatedHighlights = $stmt->fetchAll(PDO::FETCH_ASSOC);

    sendJsonResponse([
        'success' => true,
        'data' => [
            'node_id' => $nodeId,
            'node_type' => 'topic',
            'topic_name' => ucfirst($topicType),
            'topic_type' => $topicType,
            'keywords' => $keywords,
            'related_highlights' => $relatedHighlights,
            'count' => count($relatedHighlights)
        ]
    ]);
}

/**
 * Get keywords for topic type
 */
function getTopicKeywords($topicType)
{
    $keywords = [
        'concept' => ['health', 'science', 'theory', 'principle', 'concept'],
        'practice' => ['exercise', 'meditation', 'routine', 'habit', 'practice'],
        'food' => ['diet', 'nutrition', 'food', 'eating', 'meal'],
        'biomarker' => ['blood', 'glucose', 'cholesterol', 'marker', 'level'],
        'substance' => ['vitamin', 'supplement', 'mineral', 'protein', 'nutrient'],
        'health' => ['disease', 'condition', 'symptom', 'disorder', 'health']
    ];

    return $keywords[$topicType] ?? [$topicType];
}
