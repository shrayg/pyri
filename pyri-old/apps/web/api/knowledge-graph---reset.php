<?php
/**
 * Knowledge Graph Reset API
 * Completely deletes user's Personal Knowledge Graph data
 *
 * WARNING: This is a destructive operation that cannot be undone.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit(0);
}

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';

// Response helper function
function sendJsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    echo json_encode($data);
    exit();
}

// Only allow DELETE method
if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    sendJsonResponse([
        'success' => false,
        'message' => 'Only DELETE method is allowed'
    ], 405);
}

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

$action = $_GET['action'] ?? '';

flog(LEVEL_INFO, "Knowledge graph reset API called: action={$action}, user_id={$userId}", 'api');

try {
    switch ($action) {
        case 'reset_pkg':
            resetUserKnowledgeGraph($userId);
            break;

        default:
            sendJsonResponse([
                'success' => false,
                'message' => 'Invalid action specified'
            ], 400);
    }
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Knowledge graph reset error: ' . $e->getMessage(), 'api');
    sendJsonResponse([
        'success' => false,
        'message' => 'An error occurred while resetting the knowledge graph',
        'error' => IS_DEVELOPMENT ? $e->getMessage() : null
    ], 500);
}

/**
 * Reset user's complete Personal Knowledge Graph
 * Calls Persona service to delete all graph data
 */
function resetUserKnowledgeGraph($userId)
{
    flog(LEVEL_WARNING, "PKG reset requested for user_id: {$userId}", 'api');

    try {
        require_once __DIR__ . '/../components/journey2/LatticeClient.php';

        $latticeClient = new \Pyri\Journey2\LatticeClient();

        flog(LEVEL_INFO, "Calling Lattice service DELETE /lattice/users/{$userId}/lattice", 'api');

        // Delete all Lattice nodes for the user
        $response = $latticeClient->deleteUserLattice($userId);

        flog(LEVEL_WARNING, "PKG successfully reset for user_id: {$userId}", 'api');

        // Return success response
        sendJsonResponse([
            'success' => true,
            'message' => 'Knowledge graph has been completely reset',
            'data' => [
                'user_id' => $userId,
                'deleted_at' => date('Y-m-d H:i:s')
            ]
        ]);

    } catch (\Exception $e) {
        flog(LEVEL_ERROR, 'Error resetting PKG: ' . $e->getMessage(), 'api');
        throw $e;
    }
}
