<?php
/**
 * Journey 2 Response API
 *
 * Generates Pyri responses for user interactions during reading.
 * This is the core DURING flow endpoint.
 *
 * POST /api/journey2/response
 * Body: {
 *   session_id: string,
 *   trigger_type: "highlight" | "question" | "comment" | "pyri_initiated",
 *   trigger_content: string,
 *   trigger_location?: { chapter_id, character_start, character_end },
 *   chapter_context: string,
 *   conversation_history: ConversationTurn[]
 * }
 *
 * @see PYR-32 DURING Flow Orchestration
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
$required = ['session_id', 'trigger_type', 'trigger_content'];
foreach ($required as $field) {
    if (empty($input[$field])) {
        http_response_code(400);
        echo json_encode(['error' => "Missing required field: $field"]);
        exit;
    }
}

// Validate trigger type
$validTriggers = ['highlight', 'question', 'comment', 'pyri_initiated'];
if (!in_array($input['trigger_type'], $validTriggers)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid trigger_type. Valid types: ' . implode(', ', $validTriggers)]);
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

    // Session must be ready, active, or initializing
    // Note: initializing is allowed during Phase 2D testing while DSPy isn't fully integrated
    if (!in_array($sessionStatus['status'], ['ready', 'active', 'initializing'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Session is not active. Status: ' . $sessionStatus['status']]);
        exit;
    }

    // Get user Lattice from session snapshot
    $userLattice = [];
    if (isset($sessionStatus['chapter_preread'])) {
        // Use the Lattice snapshot from session start
        // In a full implementation, this would be fetched from LatticeService
    }

    // Build request for DSPy ResponseModule
    $responseRequest = [
        'session_id' => $input['session_id'],
        'trigger_type' => $input['trigger_type'],
        'trigger_content' => $input['trigger_content'],
        'trigger_location' => $input['trigger_location'] ?? null,
        'chapter_context' => $input['chapter_context'] ?? '',
        'user_lattice' => $userLattice,
        'conversation_history' => $input['conversation_history'] ?? [],
        'user_objective' => $sessionStatus['user_objective'] ?? null,
        'chapter_preread' => $sessionStatus['chapter_preread'] ?? null,
    ];

    // Call DSPy ResponseModule
    $response = $dspyClient->generateResponse($responseRequest);

    // Log behavioral signal with location context
    $signalService->logTrigger(
        $userId,
        $input['session_id'],
        $input['trigger_type'],
        $input['trigger_content'],
        $response['run_id'] ?? null,
        $input['trigger_location'] ?? null
    );

    // If there are Lattice updates, apply them
    if (!empty($response['lattice_updates'])) {
        // In full implementation, call LatticeService to apply updates
        // For now, include them in the response for the frontend
    }

    // PostHog: Track highlight/trigger processed
    PostHogService::getInstance()->capture($userId, 'highlight_processed', [
        'session_id' => $input['session_id'],
        'trigger_type' => $input['trigger_type'],
        'response_latency_ms' => $response['latency_ms'] ?? null,
        'model' => $response['model'] ?? null,
        'intervention_type' => $response['intervention_type'] ?? null,
    ]);

    echo json_encode([
        'success' => true,
        'data' => [
            'response' => $response['response_text'],
            'intervention_type' => $response['intervention_type'],
            'lattice_updates' => $response['lattice_updates'] ?? [],
            'follow_up_question' => $response['follow_up_question'] ?? null,
            'run_id' => $response['run_id'],
            'latency_ms' => $response['latency_ms'],
            'model' => $response['model'],
        ],
    ]);

} catch (Exception $e) {
    $code = $e->getCode() ?: 500;
    if ($code < 100 || $code > 599) {
        $code = 500;
    }

    http_response_code($code);
    echo json_encode([
        'error' => $e->getMessage(),
        'code' => $code,
    ]);

    flog(LEVEL_ERROR, "Journey2 Response API error: " . $e->getMessage(), 'api');
}

