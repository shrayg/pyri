<?php
/**
 * Lattice Debug API Proxy
 *
 * Provides PHP debug endpoints that proxy to the Persona Lattice Service.
 * Used for testing and debugging Lattice/Shadow Graph operations.
 *
 * Endpoints:
 * - GET  ?action=health                          - Health check
 * - GET  ?action=lattice&user_id=X               - Get user's lattice
 * - GET  ?action=lattice_node&user_id=X&name=Y   - Get specific node
 * - POST ?action=update_lattice                  - Update lattice
 * - GET  ?action=shadow_graph&user_id=X&session_id=Y - Get shadow graph
 * - POST ?action=create_shadow_graph             - Create shadow targets
 * - POST ?action=achieve_target                  - Mark target as achieved
 * - GET  ?action=delta_report&user_id=X&session_id=Y - Get delta report
 * - GET  ?action=gaps&user_id=X&session_id=Y     - Get learning gaps
 * - DELETE ?action=delete_lattice&user_id=X     - Delete user's lattice (admin)
 *
 * @see PYR-71 PHP debug endpoint proxies
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Pyri\Journey2\LatticeClient;

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    // For debug endpoints, optionally require auth
    // In production, these should be admin-only or disabled
    $requireAuth = defined('LATTICE_DEBUG_REQUIRE_AUTH') && LATTICE_DEBUG_REQUIRE_AUTH;
    if ($requireAuth) {
        require_once __DIR__ . '/shared/jwt-auth.inc.php';
        $authUserId = JWTAuth::requireAuth();
    }

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    $client = new LatticeClient();

    switch ($action) {
        // =====================================================================
        // HEALTH CHECK
        // =====================================================================
        case 'health':
            $response = $client->healthCheck();
            break;

        // =====================================================================
        // LATTICE OPERATIONS
        // =====================================================================
        case 'lattice':
            $userId = $_GET['user_id'] ?? '';
            if (empty($userId)) {
                throw new Exception('user_id is required', 400);
            }
            $response = $client->getUserLattice($userId);
            break;

        case 'lattice_node':
            $userId = $_GET['user_id'] ?? '';
            $name = $_GET['name'] ?? '';
            if (empty($userId) || empty($name)) {
                throw new Exception('user_id and name are required', 400);
            }
            $response = $client->getLatticeNode($userId, $name);
            if ($response === null) {
                throw new Exception('Node not found', 404);
            }
            break;

        case 'query_lattice':
            $userId = $_GET['user_id'] ?? '';
            if (empty($userId)) {
                throw new Exception('user_id is required', 400);
            }
            $filters = [];
            if (isset($_GET['query'])) $filters['query'] = $_GET['query'];
            if (isset($_GET['min_confidence'])) $filters['min_confidence'] = (float)$_GET['min_confidence'];
            if (isset($_GET['session_id'])) $filters['session_id'] = $_GET['session_id'];
            if (isset($_GET['limit'])) $filters['limit'] = (int)$_GET['limit'];
            $response = $client->queryLattice($userId, $filters);
            break;

        case 'update_lattice':
            if ($method !== 'POST') {
                throw new Exception('POST method required', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $userId = $input['user_id'] ?? '';
            $sessionId = $input['session_id'] ?? '';
            $sectionNumber = $input['section_number'] ?? 0;
            $sectionTitle = $input['section_title'] ?? '';
            $updates = $input['updates'] ?? [];

            if (empty($userId) || empty($sessionId) || empty($updates)) {
                throw new Exception('user_id, session_id, and updates are required', 400);
            }

            $response = $client->updateLattice(
                $userId,
                $sessionId,
                (int)$sectionNumber,
                $sectionTitle,
                $updates
            );
            break;

        case 'delete_lattice':
            if ($method !== 'DELETE') {
                throw new Exception('DELETE method required', 405);
            }
            $userId = $_GET['user_id'] ?? '';
            if (empty($userId)) {
                throw new Exception('user_id is required', 400);
            }
            $response = $client->deleteUserLattice($userId);
            break;

        // =====================================================================
        // SHADOW GRAPH OPERATIONS
        // =====================================================================
        case 'shadow_graph':
            $userId = $_GET['user_id'] ?? '';
            $sessionId = $_GET['session_id'] ?? '';
            if (empty($userId) || empty($sessionId)) {
                throw new Exception('user_id and session_id are required', 400);
            }
            $status = $_GET['status'] ?? null;
            $response = $client->getShadowGraph($userId, $sessionId, $status);
            break;

        case 'create_shadow_graph':
            if ($method !== 'POST') {
                throw new Exception('POST method required', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $userId = $input['user_id'] ?? '';
            $sessionId = $input['session_id'] ?? '';
            $chapterId = $input['chapter_id'] ?? '';
            $targets = $input['targets'] ?? [];

            if (empty($userId) || empty($sessionId) || empty($chapterId) || empty($targets)) {
                throw new Exception('user_id, session_id, chapter_id, and targets are required', 400);
            }

            $response = $client->createShadowGraph($userId, $sessionId, $chapterId, $targets);
            break;

        case 'achieve_target':
            if ($method !== 'POST') {
                throw new Exception('POST method required', 405);
            }
            $input = json_decode(file_get_contents('php://input'), true);
            $userId = $input['user_id'] ?? '';
            $targetUuid = $input['target_uuid'] ?? '';

            if (empty($userId) || empty($targetUuid)) {
                throw new Exception('user_id and target_uuid are required', 400);
            }

            $response = $client->achieveTarget($userId, $targetUuid);
            break;

        case 'delete_shadow_graph':
            if ($method !== 'DELETE') {
                throw new Exception('DELETE method required', 405);
            }
            $userId = $_GET['user_id'] ?? '';
            $sessionId = $_GET['session_id'] ?? '';
            if (empty($userId) || empty($sessionId)) {
                throw new Exception('user_id and session_id are required', 400);
            }
            $response = $client->deleteSessionShadowGraph($userId, $sessionId);
            break;

        // =====================================================================
        // DELTA ANALYSIS
        // =====================================================================
        case 'delta_report':
            $userId = $_GET['user_id'] ?? '';
            $sessionId = $_GET['session_id'] ?? '';
            if (empty($userId) || empty($sessionId)) {
                throw new Exception('user_id and session_id are required', 400);
            }
            $response = $client->getDeltaReport($userId, $sessionId);
            break;

        case 'gaps':
            $userId = $_GET['user_id'] ?? '';
            $sessionId = $_GET['session_id'] ?? '';
            if (empty($userId) || empty($sessionId)) {
                throw new Exception('user_id and session_id are required', 400);
            }
            $response = $client->getGaps($userId, $sessionId);
            break;

        // =====================================================================
        // EVOLUTION TRACKING
        // =====================================================================
        case 'evolution':
            $userId = $_GET['user_id'] ?? '';
            $name = $_GET['name'] ?? '';
            if (empty($userId) || empty($name)) {
                throw new Exception('user_id and name are required', 400);
            }
            $response = $client->getLatticeEvolution($userId, $name);
            break;

        // =====================================================================
        // DEFAULT
        // =====================================================================
        default:
            throw new Exception("Unknown action: $action. Available actions: health, lattice, lattice_node, query_lattice, update_lattice, delete_lattice, shadow_graph, create_shadow_graph, achieve_target, delete_shadow_graph, delta_report, gaps, evolution", 400);
    }

    echo json_encode($response);

} catch (Exception $e) {
    $code = $e->getCode() ?: 500;
    if ($code < 100 || $code > 599) {
        $code = 500;
    }
    http_response_code($code);
    echo json_encode([
        'error' => true,
        'message' => $e->getMessage(),
        'code' => $code
    ]);
}
