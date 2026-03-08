<?php
/**
 * Journey 2 Session API
 *
 * Manages reading session lifecycle for Journey 2.
 *
 * Endpoints:
 * - POST /api/journey2/session?action=start - Start new session (BEFORE flow)
 * - POST /api/journey2/session?action=prepare - Prepare session context
 * - GET  /api/journey2/session?action=status&session_id=xxx - Get session status
 * - POST /api/journey2/session?action=activate - Mark session active
 * - POST /api/journey2/session?action=end - End session (AFTER flow)
 *
 * @see PYR-31 BEFORE Flow Orchestration
 * @see PYR-33 AFTER Flow Orchestration
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../shared/db.inc.php';
require_once __DIR__ . '/../shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../components/journey2/SessionService.php';
require_once __DIR__ . '/../../components/journey2/PostHogService.php';

use Pyri\Journey2\SessionService;
use Pyri\Journey2\PostHogService;

// Authenticate user
$userId = AuthMiddleware::getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get action
$action = $_GET['action'] ?? '';

try {
    $pdo = getDbConnection();
    $sessionService = new SessionService($pdo);

    switch ($action) {
        case 'start':
            handleStartSession($sessionService, $userId);
            break;

        case 'prepare':
            handlePrepareSession($sessionService, $userId);
            break;

        case 'status':
            handleGetStatus($sessionService, $userId);
            break;

        case 'activate':
            handleActivateSession($sessionService, $userId);
            break;

        case 'end':
            handleEndSession($sessionService, $userId);
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action. Valid actions: start, prepare, status, activate, end']);
            exit;
    }
} catch (Exception $e) {
    $code = $e->getCode();
    // Handle non-integer error codes (e.g., PDO SQL states like '42S22')
    if (!is_int($code) || $code < 100 || $code > 599) {
        $code = 500;
    }

    http_response_code($code);
    echo json_encode([
        'error' => $e->getMessage(),
        'code' => $code,
    ]);

    flog(LEVEL_ERROR, "Journey2 Session API error: " . $e->getMessage(), 'api');
}

/**
 * Start new reading session
 *
 * POST /api/journey2/session?action=start
 * Body: { book_id, chapter_id, user_lattice?, user_objective? }
 */
function handleStartSession(SessionService $service, int $userId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON body']);
        return;
    }

    // Validate required fields
    if (empty($input['book_id']) || empty($input['chapter_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required fields: book_id, chapter_id']);
        return;
    }

    $result = $service->startSession(
        $userId,
        (int)$input['book_id'],
        (int)$input['chapter_id'],
        $input['user_lattice'] ?? [],
        $input['user_objective'] ?? null
    );

    // PostHog: Track session start
    PostHogService::getInstance()->capture($userId, 'session_started', [
        'book_id' => (int)$input['book_id'],
        'chapter_id' => (int)$input['chapter_id'],
        'session_id' => $result['session_id'] ?? null,
    ]);

    echo json_encode([
        'success' => true,
        'data' => $result,
    ]);
}

/**
 * Prepare session context (runs ChapterPreRead + TargetDelta)
 *
 * POST /api/journey2/session?action=prepare
 * Body: { session_id, chapter_text, chapter_title, book_context?, use_adlerian? }
 *
 * If use_adlerian=true, uses the Adlerian two-phase pre-read:
 * - Phase 1 (Inspectional): Claude Sonnet for structural analysis (Adler's Rules 1-4)
 * - Phase 2 (Analytical): Claude Opus for section-by-section analysis with evolving Lattice (Rules 5-8)
 *
 * @see PYR-62 Adlerian Two-Phase Pre-Read Implementation
 */
function handlePrepareSession(SessionService $service, int $userId): void {
    // Pipeline runs 7 sections × ~2.5 min each = ~18 min. Remove PHP execution limit.
    set_time_limit(0);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON body']);
        return;
    }

    // Validate required fields
    if (empty($input['session_id']) || empty($input['chapter_text']) || empty($input['chapter_title'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required fields: session_id, chapter_text, chapter_title']);
        return;
    }

    // Check if Adlerian mode is requested (defaults to true for richer analysis)
    $useAdlerian = $input['use_adlerian'] ?? true;

    $prepareStartTime = microtime(true);

    if ($useAdlerian) {
        // Use Adlerian two-phase pre-read with per-section progress updates
        // This allows frontend to poll for progress (e.g., "Processing section 3 of 7...")
        $result = $service->prepareSessionAdlerianWithProgress(
            $input['session_id'],
            $input['chapter_text'],
            $input['chapter_title'],
            $input['book_context'] ?? null
        );
    } else {
        // Use basic pre-read (legacy)
        $result = $service->prepareSession(
            $input['session_id'],
            $input['chapter_text'],
            $input['chapter_title'],
            $input['book_context'] ?? null
        );
    }

    // PostHog: Track preread completion
    $durationMs = (int)((microtime(true) - $prepareStartTime) * 1000);
    PostHogService::getInstance()->capture($userId, 'preread_completed', [
        'session_id' => $input['session_id'],
        'duration_ms' => $durationMs,
        'use_adlerian' => $useAdlerian,
        'sections_count' => $result['sections_count'] ?? null,
    ]);

    echo json_encode([
        'success' => true,
        'data' => $result,
    ]);
}

/**
 * Get session status
 *
 * GET /api/journey2/session?action=status&session_id=xxx
 */
function handleGetStatus(SessionService $service, int $userId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $sessionId = $_GET['session_id'] ?? '';
    if (empty($sessionId)) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing session_id parameter']);
        return;
    }

    $result = $service->getSessionStatus($sessionId);
    if (!$result) {
        http_response_code(404);
        echo json_encode(['error' => 'Session not found']);
        return;
    }

    echo json_encode([
        'success' => true,
        'data' => $result,
    ]);
}

/**
 * Activate session (mark as reading started)
 *
 * POST /api/journey2/session?action=activate
 * Body: { session_id }
 */
function handleActivateSession(SessionService $service, int $userId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input || empty($input['session_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing session_id']);
        return;
    }

    $success = $service->activateSession($input['session_id']);
    if (!$success) {
        http_response_code(400);
        echo json_encode(['error' => 'Cannot activate session. Session must be in ready status.']);
        return;
    }

    echo json_encode([
        'success' => true,
        'data' => ['status' => 'active'],
    ]);
}

/**
 * End session (AFTER flow)
 *
 * POST /api/journey2/session?action=end
 * Body: { session_id, transcript, lattice_after, duration_minutes }
 */
function handleEndSession(SessionService $service, int $userId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON body']);
        return;
    }

    // Validate required fields
    if (empty($input['session_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing session_id']);
        return;
    }

    $result = $service->endSession(
        $input['session_id'],
        $input['transcript'] ?? [],
        $input['lattice_after'] ?? [],
        (int)($input['duration_minutes'] ?? 0)
    );

    // PostHog: Track session end
    $transcriptTurns = count($input['transcript'] ?? []);
    PostHogService::getInstance()->capture($userId, 'session_ended', [
        'session_id' => $input['session_id'],
        'duration_minutes' => (int)($input['duration_minutes'] ?? 0),
        'transcript_turns' => $transcriptTurns,
    ]);

    echo json_encode([
        'success' => true,
        'data' => $result,
    ]);
}
