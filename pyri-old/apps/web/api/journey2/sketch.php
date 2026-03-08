<?php
require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../shared/db.inc.php';
require_once __DIR__ . '/../shared/http-methods.inc.php';
require_once __DIR__ . '/../shared/auth-middleware.inc.php';
require_once __DIR__ . '/../shared/logging.inc.php';
require_once __DIR__ . '/../../components/journey2/SketchService.php';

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

    $service = new SketchService();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $sketch = $service->getOrCreateSketch((int)$userId);
        echo json_encode(['data' => $sketch]);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON body']);
        exit;
    }

    $updates = [];
    if (array_key_exists('areas', $input)) {
        $updates['areas'] = $input['areas'];
    }
    if (array_key_exists('patterns', $input)) {
        $updates['patterns'] = $input['patterns'];
    }
    if (array_key_exists('activeObjectives', $input)) {
        $updates['activeObjectives'] = $input['activeObjectives'];
    }

    $sketch = $service->updateSketch((int)$userId, $updates);
    echo json_encode(['data' => $sketch]);

} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Journey2 sketch API error: ' . $e->getMessage(), 'journey2');
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
