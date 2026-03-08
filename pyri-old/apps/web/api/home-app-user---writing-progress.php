<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    // Get user's writing projects/sessions
    $writings = sqlSelect("
        SELECT 
            wp.id,
            wp.title,
            wp.category as type,
            wp.word_count,
            0 as target_word_count,
            wp.status,
            wp.last_modified as lastModified,
            CASE 
                WHEN wp.word_count > 0 THEN 
                    CASE wp.status
                        WHEN 'completed' THEN 100
                        WHEN 'active' THEN 75
                        WHEN 'draft' THEN 25
                        ELSE 0
                    END
                ELSE 0 
            END as progress
        FROM writing_projects wp
        WHERE wp.user_id = ? AND wp.deleted_at IS NULL
        ORDER BY wp.last_modified DESC
        LIMIT 10
    ", 'i', [$userId]);
    
    // Get user's daily writing goal from user_goals table
    $dailyGoal = sqlSelect1("
        SELECT ug.target_value as daily_goal
        FROM user_goals ug
        JOIN goal_types gt ON ug.goal_type_id = gt.id
        JOIN goal_periods gp ON ug.period_id = gp.id
        WHERE ug.user_id = ? AND gt.type_key = 'writing_words' AND gp.period_key = 'daily' AND ug.is_active = 1
        ORDER BY ug.updated_at DESC
        LIMIT 1
    ", 'i', [$userId]);
    
    // Get today's writing progress (simplified - projects modified today)
    $todayProgress = sqlSelect1("
        SELECT COALESCE(SUM(word_count), 0) as today_words
        FROM writing_projects wp
        WHERE wp.user_id = ? AND DATE(wp.last_modified) = CURDATE() AND wp.deleted_at IS NULL
    ", 'i', [$userId]);
    
    // Get writing statistics
    $stats = sqlSelect1("
        SELECT 
            COUNT(DISTINCT wp.id) as total_documents,
            COALESCE(SUM(wp.word_count), 0) as total_words,
            COUNT(CASE WHEN wp.status = 'completed' THEN 1 END) as completed_projects
        FROM writing_projects wp
        WHERE wp.user_id = ? AND wp.deleted_at IS NULL
    ", 'i', [$userId]);
    
    // Calculate writing streak (simplified - days with project modifications)
    $streak = sqlSelect1("
        SELECT COUNT(DISTINCT DATE(wp.last_modified)) as streak_days
        FROM writing_projects wp
        WHERE wp.user_id = ? 
        AND wp.last_modified >= CURDATE() - INTERVAL 30 DAY
        AND wp.deleted_at IS NULL
    ", 'i', [$userId]);
    
    // Format writings data
    $formattedWritings = array();
    foreach ($writings as $writing) {
        $formattedWritings[] = array(
            'id' => (int)$writing['id'],
            'title' => $writing['title'],
            'type' => $writing['type'] ?: 'Writing Project',
            'image' => 'https://images.unsplash.com/photo-1515378791036-0648a3ef77b2?auto=format&fit=crop&w=800&q=80', // Default placeholder
            'progress' => (int)$writing['progress'],
            'wordCount' => (int)$writing['word_count'],
            'targetWords' => (int)$writing['target_word_count'],
            'lastModified' => $writing['lastModified'],
            'status' => $writing['status']
        );
    }
    
    $writingData = array(
        'writings' => $formattedWritings,
        'totalWords' => (int)($stats['total_words'] ?? 0),
        'totalDocuments' => (int)($stats['total_documents'] ?? 0),
        'dailyGoal' => (int)($dailyGoal['daily_goal'] ?? 500), // Default to 500 words if no goal set
        'dailyProgress' => (int)($todayProgress['today_words'] ?? 0),
        'streak' => (int)($streak['streak_days'] ?? 0),
        'completedProjects' => (int)($stats['completed_projects'] ?? 0)
    );

    // Log the API request
    if (defined('DEBUG') && DEBUG) {
        flog(LEVEL_DEBUG, 'API Request: /api/writing-progress - ' . json_encode($_GET), 'API');
    }

    http_response_code(200);
    echo json_encode($writingData);

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in writing-progress: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'error' => 'Internal server error',
        'message' => 'Could not load writing progress'
    ));
}
?>