<?php
require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../shared/db.inc.php';
require_once __DIR__ . '/../shared/http-methods.inc.php';
require_once __DIR__ . '/../shared/auth-middleware.inc.php';
require_once __DIR__ . '/../shared/logging.inc.php';
require_once __DIR__ . '/../../components/journey2/TranscriptService.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

allowGetAndPost();

try {
    $userId = AuthMiddleware::getCurrentUserId();
    if (!$userId) {
        http_response_code(401);
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }

    $service = new TranscriptService();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $sessionId = $_GET['sessionId'] ?? null;
        if (!$sessionId) {
            http_response_code(400);
            echo json_encode(['error' => 'sessionId is required']);
            exit;
        }

        $session = $service->getSession($sessionId, (int)$userId, true);
        echo json_encode(['data' => $session]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON body']);
        exit;
    }

    $action = $_GET['action'] ?? $input['action'] ?? null;
    if (!$action) {
        http_response_code(400);
        echo json_encode(['error' => 'action is required']);
        exit;
    }

    if ($action === 'start') {
        $bookId = isset($input['bookId']) ? (int)$input['bookId'] : null;
        $chapterId = isset($input['chapterId']) ? (int)$input['chapterId'] : null;
        if (!$bookId || !$chapterId) {
            http_response_code(400);
            echo json_encode(['error' => 'bookId and chapterId are required']);
            exit;
        }

        $session = $service->createSession((int)$userId, $bookId, $chapterId);
        echo json_encode(['data' => $session]);
        exit;
    }

    if ($action === 'turn') {
        $sessionId = $input['sessionId'] ?? null;
        $role = $input['role'] ?? null;
        $content = $input['content'] ?? null;

        if (!$sessionId || !$role || !$content) {
            http_response_code(400);
            echo json_encode(['error' => 'sessionId, role, and content are required']);
            exit;
        }

        if (!in_array($role, ['user', 'pyri'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'role must be user or pyri']);
            exit;
        }

        $turn = $service->addTurn(
            $sessionId,
            (int)$userId,
            $role,
            $content,
            $input['triggerType'] ?? null,
            $input['interventionType'] ?? null
        );

        echo json_encode(['data' => $turn]);
        exit;
    }

    if ($action === 'end') {
        $sessionId = $input['sessionId'] ?? null;
        if (!$sessionId) {
            http_response_code(400);
            echo json_encode(['error' => 'sessionId is required']);
            exit;
        }

        $status = $input['status'] ?? 'completed';
        $session = $service->endSession($sessionId, (int)$userId, $status);
        echo json_encode(['data' => $session]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unknown action']);

} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Journey2 transcript API error: ' . $e->getMessage(), 'journey2');
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
