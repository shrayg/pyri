<?php
/**
 * Journey 2 Highlight Trigger API
 *
 * Fire-and-forget endpoint that processes highlight events for Lattice updates.
 * Called asynchronously from NotesManager after a highlight is saved.
 *
 * POST /api/journey2/highlight-trigger
 *
 * @see PYR-xxx Highlight → Lattice Feature
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../shared/db.inc.php';
require_once __DIR__ . '/../shared/auth-middleware.inc.php';
require_once __DIR__ . '/../../components/journey2/DSPyClient.php';
require_once __DIR__ . '/../../components/journey2/LatticeClient.php';
require_once __DIR__ . '/../../components/journey2/BehavioralSignalService.php';

use Pyri\Journey2\DSPyClient;
use Pyri\Journey2\LatticeClient;
use Pyri\Journey2\BehavioralSignalService;

// Authenticate user
$userId = AuthMiddleware::getCurrentUserId();
if (!$userId) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

$sessionId = $input['session_id'] ?? null;
$triggerType = $input['trigger_type'] ?? 'highlight';
$triggerContent = $input['trigger_content'] ?? '';
$triggerLocation = $input['trigger_location'] ?? null;
$chapterContext = $input['chapter_context'] ?? '';
$noteText = $input['note_text'] ?? '';
$shadowNodes = $input['shadow_nodes'] ?? [];

if (!$sessionId || !$triggerContent) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing required fields: session_id, trigger_content']);
    exit;
}

try {
    $pdo = getDbConnection();
    $dspyClient = new DSPyClient();
    $latticeClient = new LatticeClient();
    $signalService = new BehavioralSignalService($pdo);

    // Build trigger content with note if present
    $fullTriggerContent = $triggerContent;
    if ($noteText) {
        $fullTriggerContent .= "\n\nUser's note: " . $noteText;
    }

    // Call Bayesian update endpoint on AI service
    $response = $dspyClient->bayesianUpdate([
        'user_id' => (string)$userId,
        'session_id' => $sessionId,
        'trigger' => [
            'type' => $triggerType,
            'content' => $fullTriggerContent,
            'chapter_context' => $chapterContext,
            'location' => $triggerLocation,
        ],
        'current_lattice' => [], // Will be fetched by AI service from Neo4j
        'shadow_nodes' => $shadowNodes,
    ]);

    // Log behavioral signal
    $signalService->logTrigger(
        $userId,
        $sessionId,
        $triggerType,
        $triggerContent,
        $response['event_id'] ?? null,
        $triggerLocation
    );

    // Mark achieved shadow targets
    $warnings = [];
    if (!empty($response['shadow_updates'])) {
        foreach ($response['shadow_updates'] as $update) {
            if (($update['new_status'] ?? '') === 'achieved' && !empty($update['id'])) {
                try {
                    $latticeClient->achieveTarget((string)$userId, $update['id']);
                } catch (\Exception $e) {
                    flog(LEVEL_WARNING, "Failed to mark target achieved: " . $e->getMessage(), 'api');
                    $warnings[] = "Failed to mark target '{$update['id']}' as achieved: " . $e->getMessage();
                }
            }
        }
    }

    $result = [
        'success' => empty($warnings),
        'applied_changes' => $response['applied_changes'] ?? [],
        'shadow_updates' => $response['shadow_updates'] ?? [],
    ];
    if (!empty($warnings)) {
        $result['warnings'] = $warnings;
        $result['partial_success'] = true;
    }
    echo json_encode($result);

} catch (\Exception $e) {
    flog(LEVEL_ERROR, "Highlight trigger FAILED: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Lattice update failed: ' . $e->getMessage(),
    ]);
}
