<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once('shared/http-methods.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/auth-middleware.inc.php';



// Set JSON header for regular API responses
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow GET requests for retrieving user profile (RESTful)
requireGetMethod();

try {
    // Get authenticated user ID (supports Cognito tokens and legacy sessions)
    $userId = AuthMiddleware::getCurrentUserId();
    
    if (!$userId) {
        // User is not authenticated - return 401
        http_response_code(401);
        echo json_encode([
            'error' => 'Authentication required',
            'code' => 'AUTH_REQUIRED',
            'message' => 'Please sign in to access your profile'
        ]);
        exit;
    }
    
    $user = sqlSelect1("SELECT CONCAT(first_name, ' ', last_name) as name, email, profile_completion, avatar, created_at as join_date, theme, notifications, newsletter FROM users WHERE id = ?", 'i', [$userId]);
    
    if (!$user) {
        throw new Exception('User not found');
    }

    // Get user's reading pace level from their reading goals
    $readingPaceQuery = "SELECT pace_level FROM user_goals ug 
                        JOIN goal_types gt ON ug.goal_type_id = gt.id 
                        WHERE ug.user_id = ? AND gt.category = 'reading' AND ug.is_active = 1 
                        LIMIT 1";
    $readingPaceResult = sqlSelect1($readingPaceQuery, 'i', [$userId]);
    $readingPaceLevel = $readingPaceResult ? (int)$readingPaceResult['pace_level'] : 3; // Default to average pace
    
    $userProfile = array(
        'name' => $user['name'],
        'email' => $user['email'],
        'profileCompletion' => (int)$user['profile_completion'],
        'avatar' => $user['avatar'] ? '/api/_user-avatar?user_id=' . $userId : null,
        'joinDate' => $user['join_date'],
        'preferences' => array(
            'theme' => $user['theme'],
            'notifications' => (bool)$user['notifications'],
            'newsletter' => (bool)$user['newsletter']
        ),
        'profileCompletionSteps' => array(
            'total' => PROFILE_COMPLETION_STEPS,
            'current' => round(($user['profile_completion'] / 100) * PROFILE_COMPLETION_STEPS)
        ),
        'readingPaceLevel' => $readingPaceLevel
    );

    // Log the API request
    if (defined('DEBUG') && DEBUG) {
        flog(LEVEL_DEBUG, 'API Request: /api/user-profile - ' . json_encode($_GET), 'API');
    }

    http_response_code(200);
    echo json_encode($userProfile);

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in user-profile: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'error' => 'Internal server error',
        'message' => 'Could not load user profile'
    ));
}
?>