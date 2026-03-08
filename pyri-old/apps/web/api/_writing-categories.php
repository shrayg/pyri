<?php
include '../config/config.inc.php';
require_once './shared/db.inc.php';
require_once './shared/http-methods.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Only allow GET requests for retrieving writing categories (RESTful)
requireGetMethod();

try {
    handleGetCategories();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error', 'message' => $e->getMessage()]);
}

function handleGetCategories() {
    global $dblink;
    
    $include_stats = $_GET['include_stats'] ?? 'false';
    $user_id = getCurrentUserId();
    
    if ($include_stats === 'true' && $user_id) {
        // Get categories with usage statistics for the current user
        $sql = "SELECT wc.*, 
                       COUNT(wp.id) as project_count,
                       COUNT(CASE WHEN wp.status = 'active' THEN 1 END) as active_count,
                       COUNT(CASE WHEN wp.status = 'completed' THEN 1 END) as completed_count,
                       MAX(wp.updated_at) as last_used
                FROM writing_categories wc
                LEFT JOIN writing_projects wp ON wc.category_name = wp.category AND wp.user_id = ?
                GROUP BY wc.id
                ORDER BY wc.sort_order, wc.category_name";
        
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $categories = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_stmt_close($stmt);
    } else {
        // Get categories without statistics
        $sql = "SELECT * FROM writing_categories ORDER BY sort_order, category_name";
        $result = mysqli_query($dblink, $sql);
        $categories = mysqli_fetch_all($result, MYSQLI_ASSOC);
    }
    
    // Format the response
    $formatted_categories = [];
    foreach ($categories as $category) {
        $formatted_category = [
            'id' => $category['id'],
            'category_name' => $category['category_name'],
            'description' => $category['description'] ?? null,
            'sort_order' => $category['sort_order']
        ];
        
        // Add statistics if requested
        if ($include_stats === 'true' && $user_id) {
            $formatted_category['stats'] = [
                'total_projects' => intval($category['project_count'] ?? 0),
                'active_projects' => intval($category['active_count'] ?? 0),
                'completed_projects' => intval($category['completed_count'] ?? 0),
                'last_used' => $category['last_used']
            ];
        }
        
        $formatted_categories[] = $formatted_category;
    }
    
    echo json_encode([
        'success' => true,
        'data' => $formatted_categories,
        'meta' => [
            'total_categories' => count($formatted_categories),
            'include_stats' => $include_stats === 'true'
        ]
    ]);
}

?>