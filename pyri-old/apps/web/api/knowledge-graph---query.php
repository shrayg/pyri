<?php
/**
 * Knowledge Graph Query API
 * Fetches user's personal knowledge graph data from AI service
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

$action = $_GET['action'] ?? '';

flog(LEVEL_INFO, "Knowledge graph API called: action={$action}, user_id={$userId}", 'api');

try {
    switch ($action) {
        case 'get_user_graph':
            flog(LEVEL_INFO, "Calling getUserGraph for user {$userId}", 'api');
            getUserGraph($userId);
            break;

        case 'get_topics':
            getTopics($userId);
            break;

        case 'get_insights':
            getInsights($userId);
            break;

        case 'get_sources':
            getSources($userId);
            break;

        default:
            sendJsonResponse([
                'success' => false,
                'message' => 'Invalid action specified'
            ], 400);
    }
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Knowledge graph query error: ' . $e->getMessage(), 'api');
    sendJsonResponse([
        'success' => false,
        'message' => 'An error occurred while fetching graph data',
        'error' => IS_DEVELOPMENT ? $e->getMessage() : null
    ], 500);
}

/**
 * Compute conceptual maturity stage from V3 properties
 * Mirrors compute_maturity() from spac_schema.py
 */
function computeMaturity($alpha, $beta, $generativity, $evidenceWeight) {
    if ($generativity >= 0.5 && $evidenceWeight >= 0.5) return 'generative';
    if ($alpha > 5 && $generativity >= 0.2 && $evidenceWeight >= 0.3) return 'integrated';
    if ($alpha > 2) return 'partial';
    if ($alpha > 1 || $evidenceWeight > 0) return 'fast_mapped';
    return 'placeholder';
}

/**
 * Get complete user knowledge graph from AI service
 */
function getUserGraph($userId)
{
    flog(LEVEL_INFO, "getUserGraph called for user_id: {$userId}", 'api');

    // Initialize response structure
    $graphData = [
        'nodes' => [],
        'relationships' => [],
        'topics' => [],
        'insights' => [],
        'sources' => [],
        'graphUrl' => null
    ];

    try {
        // Use LatticeClient to call AI service
        require_once __DIR__ . '/../components/journey2/LatticeClient.php';

        $latticeClient = new \Pyri\Journey2\LatticeClient();

        // Get lattice graph (nodes + edges + topics)
        $latticeResponse = $latticeClient->getUserLatticeGraph($userId);

        // Transform lattice nodes to graph format
        if (isset($latticeResponse['nodes']) && is_array($latticeResponse['nodes'])) {
            foreach ($latticeResponse['nodes'] as $node) {
                $alpha = $node['confidence_alpha'] ?? 1;
                $beta = $node['confidence_beta'] ?? 1;
                $graphData['nodes'][] = [
                    'id' => $node['uuid'] ?? '',
                    'name' => $node['display_name'] ?? $node['canonical_name'] ?? 'Unknown',
                    'type' => $node['node_type'] ?? 'fact',
                    'layer' => (isset($node['neo4j_label']) && $node['neo4j_label'] === 'pyri_target') ? 'shadow' : 'lattice',
                    'properties' => [
                        'confidence_alpha' => $alpha,
                        'confidence_beta' => $beta,
                        'evidence_weight' => $node['evidence_weight'] ?? 0,
                        'prior_strength' => $node['prior_strength'] ?? 0,
                        'generativity' => $node['generativity'] ?? 0,
                    ],
                    'maturity' => computeMaturity($alpha, $beta, $node['generativity'] ?? 0, $node['evidence_weight'] ?? 0),
                    'description' => $node['description'] ?? '',
                    'source_session_id' => $node['source_session_id'] ?? null,
                    'created_at' => $node['created_at'] ?? null,
                    'updated_at' => $node['updated_at'] ?? null,
                ];
            }
        }

        // Store raw edges for resolution after shadow targets are loaded
        $rawEdges = $latticeResponse['edges'] ?? [];

        // Build canonical→display name lookup (lattice nodes first, shadow added later)
        $canonicalToDisplay = [];
        if (isset($latticeResponse['nodes']) && is_array($latticeResponse['nodes'])) {
            foreach ($latticeResponse['nodes'] as $orig) {
                $cn = $orig['canonical_name'] ?? '';
                if ($cn) {
                    $canonicalToDisplay[$cn] = $orig['display_name'] ?? $cn;
                }
            }
        }

        // Add topics from AI service
        if (isset($latticeResponse['topics']) && is_array($latticeResponse['topics'])) {
            $graphData['topics'] = $latticeResponse['topics'];
        }

        // Try to get shadow graph targets for additional nodes
        // Find the most recent active/ready session for this user
        try {
            $pdo = getDbConnection();
            $sessionStmt = $pdo->prepare("
                SELECT id FROM journey2_sessions
                WHERE user_id = :user_id
                  AND status IN ('active', 'ready', 'completed', 'preparing')
                  AND preread_phase = 'complete'
                ORDER BY created_at DESC
                LIMIT 1
            ");
            $sessionStmt->execute(['user_id' => $userId]);
            $recentSession = $sessionStmt->fetch(\PDO::FETCH_ASSOC);

            if ($recentSession && !empty($recentSession['id'])) {
                $sessionId = $recentSession['id'];
                flog(LEVEL_DEBUG, "Found recent session for shadow graph: {$sessionId}", 'api');
            } else {
                $sessionId = null;
                flog(LEVEL_DEBUG, "No recent session found for shadow graph", 'api');
            }

            // Get active shadow targets (these show as [Target] nodes in the UI)
            $shadowResponse = $sessionId
                ? $latticeClient->getShadowGraph($userId, $sessionId, 'active')
                : ['targets' => []];
            if (isset($shadowResponse['targets']) && is_array($shadowResponse['targets'])) {
                foreach ($shadowResponse['targets'] as $target) {
                    $alpha = $target['confidence_alpha'] ?? 1;
                    $beta = $target['confidence_beta'] ?? 1;
                    $graphData['nodes'][] = [
                        'id' => $target['uuid'] ?? '',
                        'name' => $target['display_name'] ?? $target['canonical_name'] ?? 'Unknown',
                        'type' => $target['node_type'] ?? 'fact',
                        'layer' => 'shadow',
                        'properties' => [
                            'confidence_alpha' => $alpha,
                            'confidence_beta' => $beta,
                            'evidence_weight' => $target['evidence_weight'] ?? 0,
                            'prior_strength' => $target['prior_strength'] ?? 0,
                            'generativity' => $target['generativity'] ?? 0,
                        ],
                        'maturity' => computeMaturity($alpha, $beta, $target['generativity'] ?? 0, $target['evidence_weight'] ?? 0),
                        'status' => $target['status'] ?? 'active',
                        'importance' => $target['importance'] ?? 'should_grasp',
                        'session_id' => $target['session_id'] ?? null,
                        'chapter_id' => $target['chapter_id'] ?? null,
                    ];
                }
            }
        } catch (\Exception $e) {
            // Shadow graph is optional - don't fail if not available
            flog(LEVEL_DEBUG, "Shadow graph not available: " . $e->getMessage(), 'api');
        }

        // Add shadow target canonical→display names to lookup map from original API data
        if (isset($shadowResponse['targets']) && is_array($shadowResponse['targets'])) {
            foreach ($shadowResponse['targets'] as $target) {
                $cn = $target['canonical_name'] ?? '';
                if ($cn) {
                    $canonicalToDisplay[$cn] = $target['display_name'] ?? $target['canonical_name'] ?? $cn;
                }
            }
        }

        // Now resolve edges to relationships (after both lattice + shadow names are in the map)
        if (!empty($rawEdges)) {
            foreach ($rawEdges as $edge) {
                $sourceName = $edge['source'] ?? '';
                $targetName = $edge['target'] ?? '';
                $sourceDisplayName = $canonicalToDisplay[$sourceName] ?? $sourceName;
                $targetDisplayName = $canonicalToDisplay[$targetName] ?? $targetName;

                $graphData['relationships'][] = [
                    'source' => $sourceDisplayName,
                    'target' => $targetDisplayName,
                    'type' => strtoupper($edge['type'] ?? 'RELATED_TO'),
                    'strength' => $edge['strength'] ?? 0.5,
                    'confidence' => $edge['confidence'] ?? 0.5,
                    'layer' => $edge['layer'] ?? 'lattice',
                ];
            }
        }

        // Aggregate shadow node types into topics
        $shadowTypeCounts = [];
        foreach ($graphData['nodes'] as $gNode) {
            if ($gNode['layer'] === 'shadow') {
                $nt = $gNode['type'] ?? 'fact';
                $shadowTypeCounts[$nt] = ($shadowTypeCounts[$nt] ?? 0) + 1;
            }
        }
        if (!empty($shadowTypeCounts)) {
            // Merge shadow counts into existing topics or add new shadow topics
            $existingTopicTypes = array_column($graphData['topics'], 'type');
            foreach ($shadowTypeCounts as $nt => $count) {
                $idx = array_search($nt, $existingTopicTypes);
                if ($idx !== false) {
                    // Add shadow_count alongside existing lattice count
                    $graphData['topics'][$idx]['shadow_count'] = $count;
                } else {
                    $graphData['topics'][] = [
                        'id' => "type_{$nt}",
                        'name' => ucfirst($nt),
                        'type' => $nt,
                        'count' => 0,
                        'shadow_count' => $count,
                    ];
                }
            }
        }

        // Build pagination info
        $graphData['pagination'] = [
            'next_cursor' => null,
            'has_more' => false,
            'total_count' => count($graphData['nodes'])
        ];

        // Aggregate sources from user's reading sessions
        try {
            $pdo = getDbConnection();
            $sourceStmt = $pdo->prepare("
                SELECT
                    b.id as book_id,
                    b.title,
                    b.author,
                    COUNT(DISTINCT c.id) as connection_count,
                    MAX(s.created_at) as last_read
                FROM books b
                JOIN user_reading_sessions s ON s.book_id = b.id
                LEFT JOIN book_chunks c ON c.book_id = b.id
                WHERE s.user_id = :user_id
                GROUP BY b.id
                ORDER BY last_read DESC
                LIMIT 50
            ");
            $sourceStmt->execute(['user_id' => $userId]);
            $graphData['sources'] = $sourceStmt->fetchAll(\PDO::FETCH_ASSOC);
            flog(LEVEL_DEBUG, "Fetched " . count($graphData['sources']) . " sources for user", 'api');
        } catch (\Exception $e) {
            flog(LEVEL_DEBUG, "Error fetching sources: " . $e->getMessage(), 'api');
            $graphData['sources'] = [];
        }

        flog(LEVEL_DEBUG, "Successfully fetched graph data: " . count($graphData['nodes']) . " nodes", 'api');

        sendJsonResponse([
            'success' => true,
            'data' => $graphData
        ]);

    } catch (Exception $e) {
        flog(LEVEL_ERROR, 'Error fetching lattice data: ' . $e->getMessage(), 'api');
        throw $e;
    }
}

/**
 * Sanitize a string to create a safe ID
 */
function sanitizeId($str)
{
    return preg_replace('/[^a-z0-9_-]/i', '_', strtolower($str));
}
/**
 * Get topics only
 */
function getTopics($userId)
{
    // Re-use getUserGraph logic but return only topics
    getUserGraph($userId); // This already sends the full response
    // Note: In a production system, we might want to optimize this
    // to fetch only topics from the AI service if available
}

/**
 * Get insights only
 */
function getInsights($userId)
{
    // Re-use getUserGraph logic but return only insights
    getUserGraph($userId); // This already sends the full response
}

/**
 * Get sources only
 */
function getSources($userId)
{
    // Re-use getUserGraph logic but return only sources
    getUserGraph($userId); // This already sends the full response
}
