<?php
/**
 * User Onboarding Status API
 * 
 * Determines if a user is new (needs onboarding) or returning (goes to app)
 * Based on their profile completion and activity history
 */

require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once('shared/http-methods.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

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

// Only allow GET requests
requireGetMethod();

try {
    // Get authenticated user ID (supports Cognito tokens and legacy sessions)
    $userId = AuthMiddleware::getCurrentUserId();
    
    if (!$userId) {
        throw new Exception('User not authenticated');
    }
    
    // Get user details from database
    $user = sqlSelect1("SELECT id, first_name, last_name, email, profile_completion, created_at, last_login, cognito_sub, status FROM users WHERE id = ?", 'i', [$userId]);
    
    if (!$user) {
        throw new Exception('User not found in database');
    }
    
    // Determine if user is new or returning
    $isNewUser = false;
    $redirectTo = 'home-app-user'; // Default for returning users
    
    // Check if user was just created (within last 5 minutes)
    $createdAt = strtotime($user['created_at']);
    $fiveMinutesAgo = time() - (5 * 60);
    $recentlyCreated = $createdAt > $fiveMinutesAgo;
    
    // Check if user has completed onboarding by selecting intellectual domains
    $hasCompletedOnboarding = false;
    $onboardingCheck = sqlSelect1("SELECT COUNT(*) as count FROM user_intellectual_domains WHERE user_id = ? AND is_selected = 1", 'i', [$userId]);
    if ($onboardingCheck && $onboardingCheck['count'] > 0) {
        $hasCompletedOnboarding = true;
    }
    
    // Check profile completion (consider user new if less than 50% complete)
    $profileCompletion = (int)$user['profile_completion'];
    $lowProfileCompletion = $profileCompletion < 50;
    
    // Check if user has Cognito sub but was just migrated
    $isCognitoUser = !empty($user['cognito_sub']);
    $wasMigrated = $isCognitoUser && !$recentlyCreated; // Has Cognito sub but account is older
    
    // Check if user has any activity (reading progress, goals, etc.)
    $hasActivity = false;
    
    // Check for reading progress
    $readingProgress = sqlSelect1("SELECT COUNT(*) as count FROM user_reading_progress WHERE user_id = ?", 'i', [$userId]);
    
    if ($readingProgress && $readingProgress['count'] > 0) {
        $hasActivity = true;
    }
    
    // Check for user goals
    if (!$hasActivity) {
        $userGoals = sqlSelect1("SELECT COUNT(*) as count FROM user_goals WHERE user_id = ?", 'i', [$userId]);
        
        if ($userGoals && $userGoals['count'] > 0) {
            $hasActivity = true;
        }
    }
    
    // Check for library activity
    if (!$hasActivity) {
        $libraryActivity = sqlSelect1("SELECT COUNT(*) as count FROM user_book_access WHERE user_id = ? AND deleted_at IS NULL", 'i', [$userId]);
        
        if ($libraryActivity && $libraryActivity['count'] > 0) {
            $hasActivity = true;
        }
    }
    
    // Decision logic for new vs returning user
    // If user hasn't completed onboarding, they go to onboarding page (never again after completion)
    if (!$hasCompletedOnboarding) {
        $isNewUser = true;
        $redirectTo = 'onboarding';
    } else if (!$hasActivity) {
        // User completed onboarding but hasn't added any books/notes yet - show home-new-user
        $isNewUser = true;
        $redirectTo = 'home-new-user';
    } else {
        // User has completed onboarding and has activity - show home-app-user
        $isNewUser = false;
        $redirectTo = 'home-app-user';
    }
    
    // Prepare response
    $response = [
        'success' => true,
        'data' => [
            'user_id' => $userId,
            'is_new_user' => $isNewUser,
            'redirect_to' => $redirectTo,
            'user_status' => [
                'email' => $user['email'],
                'profile_completion' => $profileCompletion,
                'has_activity' => $hasActivity,
                'has_completed_onboarding' => $hasCompletedOnboarding,
                'is_cognito_user' => $isCognitoUser,
                'account_age_minutes' => round((time() - $createdAt) / 60),
                'last_login' => $user['last_login']
            ],
            'decision_factors' => [
                'recently_created' => $recentlyCreated,
                'low_profile_completion' => $lowProfileCompletion,
                'was_migrated' => $wasMigrated,
                'has_activity' => $hasActivity,
                'has_completed_onboarding' => $hasCompletedOnboarding
            ]
        ]
    ];
    
    // Log the decision for debugging
    flog(LEVEL_INFO, 'User onboarding status decision: user_id=' . $userId . 
         ', is_new=' . ($isNewUser ? 'true' : 'false') . 
         ', redirect=' . $redirectTo . 
         ', has_completed_onboarding=' . ($hasCompletedOnboarding ? 'true' : 'false') .
         ', has_activity=' . ($hasActivity ? 'true' : 'false') . 
         ', factors=' . json_encode($response['data']['decision_factors']), 'auth');
    
    http_response_code(200);
    echo json_encode($response);

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in user-onboarding-status: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error',
        'message' => 'Could not determine user onboarding status'
    ]);
}
?>