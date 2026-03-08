<?php
/**
 * Journey 2 Chat API
 *
 * Proxies chat requests to the AI service chat agent.
 * The chat agent uses tools (vector search, web search, lattice search)
 * to answer user questions intelligently.
 *
 * POST /api/journey2/chat
 * Body: {
 *   query: string,           // User's message
 *   session_id: string,      // Journey 2 session ID
 *   conversation_history?: Array<{role: string, content: string}>
 * }
 *
 * @see pyri-chat-requirements-v2.md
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
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../shared/db.inc.php';
require_once __DIR__ . '/../shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../components/journey2/DSPyClient.php';
require_once __DIR__ . '/../../components/journey2/SessionService.php';
require_once __DIR__ . '/../../components/journey2/BehavioralSignalService.php';
require_once __DIR__ . '/../../components/journey2/PostHogService.php';

use Pyri\Journey2\DSPyClient;
use Pyri\Journey2\SessionService;
use Pyri\Journey2\BehavioralSignalService;
use Pyri\Journey2\PostHogService;

// Authenticate user
$userId = AuthMiddleware::getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Parse request
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON body']);
    exit;
}

// Validate required fields
if (empty($input['query'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required field: query']);
    exit;
}

if (empty($input['session_id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Missing required field: session_id']);
    exit;
}

try {
    $pdo = getDbConnection();
    $dspyClient = new DSPyClient();
    $sessionService = new SessionService($pdo, $dspyClient);
    $signalService = new BehavioralSignalService($pdo);

    // Get session context
    $sessionStatus = $sessionService->getSessionStatus($input['session_id']);
    if (!$sessionStatus) {
        http_response_code(404);
        echo json_encode(['error' => 'Session not found']);
        exit;
    }

    // Get book info from session
    $bookId = $sessionStatus['book_id'] ?? null;
    if (!$bookId) {
        http_response_code(400);
        echo json_encode(['error' => 'Session has no book associated']);
        exit;
    }

    // Fetch book details
    $bookStmt = $pdo->prepare('SELECT id, title, author FROM books WHERE id = ?');
    $bookStmt->execute([$bookId]);
    $book = $bookStmt->fetch(PDO::FETCH_ASSOC);
    if (!$book) {
        http_response_code(400);
        echo json_encode(['error' => 'Book not found']);
        exit;
    }

    // Get current chapter info if available
    $chapterNumber = null;
    $chapterTitle = null;
    if (!empty($sessionStatus['current_chapter_id'])) {
        $chapterStmt = $pdo->prepare('SELECT chapter_number, title FROM book_chapters WHERE id = ?');
        $chapterStmt->execute([$sessionStatus['current_chapter_id']]);
        $chapter = $chapterStmt->fetch(PDO::FETCH_ASSOC);
        if ($chapter) {
            $chapterNumber = $chapter['chapter_number'];
            $chapterTitle = $chapter['title'];
        }
    }

    // Get user sketch if available
    $userSketch = null;
    if (!empty($sessionStatus['user_sketch'])) {
        $userSketch = json_decode($sessionStatus['user_sketch'], true);
    }

    // Get objectives if available (table may not exist in all environments)
    $objectives = [];
    try {
        $objStmt = $pdo->prepare('SELECT objective FROM journey2_objectives WHERE session_id = ? AND status = "active"');
        $objStmt->execute([$input['session_id']]);
        while ($obj = $objStmt->fetch(PDO::FETCH_ASSOC)) {
            $objectives[] = $obj['objective'];
        }
    } catch (PDOException $e) {
        // Table may not exist yet - objectives are optional
        flog(LEVEL_WARNING, "journey2_objectives table not found, continuing without objectives", 'api');
    }

    // Build chat request for AI service
    $chatRequest = [
        'query' => $input['query'],
        'user_id' => (string)$userId,
        'session_id' => $input['session_id'],
        'book_id' => (int)$bookId,
        'book_title' => $book['title'],
        'book_author' => $book['author'],
        'chapter_number' => $chapterNumber,
        'chapter_title' => $chapterTitle,
        'user_sketch' => $userSketch,
        'objectives' => $objectives,
        'conversation_history' => $input['conversation_history'] ?? [],
    ];

    // Call AI service chat endpoint
    $response = $dspyClient->chat($chatRequest);

    // Log the chat interaction as a behavioral signal
    $signalService->logTrigger(
        $userId,
        $input['session_id'],
        'question',  // Chat messages are treated as questions
        $input['query'],
        null,
        null
    );

    // PostHog: Track chat interaction
    PostHogService::getInstance()->capture($userId, 'chat_message', [
        'session_id' => $input['session_id'],
        'tools_used' => $response['tools_used'] ?? [],
        'routing_layer' => $response['routing']['layer_used'] ?? null,
        'routing_confidence' => $response['routing']['confidence'] ?? null,
        'processing_time_ms' => $response['processing_time_ms'] ?? null,
    ]);

    echo json_encode([
        'success' => true,
        'data' => [
            'message' => $response['message'],
            'tools_used' => $response['tools_used'],
            'routing' => $response['routing'],
            'processing_time_ms' => $response['processing_time_ms'],
        ],
    ]);

} catch (Exception $e) {
    $code = $e->getCode();
    // Ensure code is a valid HTTP status code (integer between 100-599)
    if (!is_int($code) || $code < 100 || $code > 599) {
        $code = 500;
    }

    http_response_code($code);
    echo json_encode([
        'error' => $e->getMessage(),
        'code' => $code,
    ]);

    flog(LEVEL_ERROR, "Journey2 Chat API error: " . $e->getMessage(), 'api');
}
