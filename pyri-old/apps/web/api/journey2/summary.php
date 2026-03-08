<?php
/**
 * Journey 2 Summary API
 *
 * Generates session summary using the DSPy SummaryModule.
 * This is part of the AFTER flow.
 *
 * POST /api/journey2/summary
 * Body: {
 *   session_id: string,
 *   transcript: ConversationTurn[],
 *   lattice_after: LatticeNode[],
 *   duration_minutes: number
 * }
 *
 * @see PYR-33 AFTER Flow Orchestration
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

use Pyri\Journey2\DSPyClient;
use Pyri\Journey2\SessionService;
use Pyri\Journey2\BehavioralSignalService;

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

    // End session and generate summary
    $result = $sessionService->endSession(
        $input['session_id'],
        $input['transcript'] ?? [],
        $input['lattice_after'] ?? [],
        (int)($input['duration_minutes'] ?? 0)
    );

    // Log session end signal
    $signalService->logSessionEnd($userId, $input['session_id'], [
        'duration_minutes' => $input['duration_minutes'] ?? 0,
        'transcript_length' => count($input['transcript'] ?? []),
    ]);

    echo json_encode([
        'success' => true,
        'data' => $result,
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

    flog(LEVEL_ERROR, "Journey2 Summary API error: " . $e->getMessage(), 'api');
}

