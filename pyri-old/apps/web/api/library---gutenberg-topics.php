<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/http-methods.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Only allow GET requests for retrieving Gutenberg topics (RESTful)
requireGetMethod();

$response = ['success' => false, 'message' => '', 'topics' => []];

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get all active Gutenberg topics
        $query = "
            SELECT 
                id,
                topic_key,
                topic_name,
                description,
                category,
                sort_order
            FROM gutenberg_topics 
            WHERE is_active = 1 
            ORDER BY sort_order ASC, topic_name ASC
        ";
        
        $topics = sqlSelect($query);
        
        if ($topics) {
            // Format for Select2
            $formattedTopics = [];
            $currentCategory = '';
            
            foreach ($topics as $topic) {
                // Group by category for better organization
                if ($topic['category'] !== $currentCategory) {
                    $currentCategory = $topic['category'];
                    
                    // Add category header (optgroup)
                    $formattedTopics[] = [
                        'text' => ucfirst($currentCategory),
                        'children' => []
                    ];
                }
                
                // Add topic to current category
                $topicData = [
                    'id' => $topic['topic_key'],
                    'text' => $topic['topic_name'],
                    'title' => $topic['description'] // Tooltip
                ];
                
                // Add to the last category group
                $lastIndex = count($formattedTopics) - 1;
                if ($lastIndex >= 0 && isset($formattedTopics[$lastIndex]['children'])) {
                    $formattedTopics[$lastIndex]['children'][] = $topicData;
                } else {
                    // If no category grouping, add directly
                    $formattedTopics[] = $topicData;
                }
            }
            
            $response['success'] = true;
            $response['topics'] = $formattedTopics;
            $response['total_count'] = count($topics);
        } else {
            $response['message'] = 'No topics found';
            $response['topics'] = [];
        }
        
    } else {
        $response['message'] = 'Method not allowed';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Error loading topics: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Gutenberg topics API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>