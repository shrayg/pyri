<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$userId = JWTAuth::requireAuth();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? 'load';
        
        switch ($action) {
            case 'load':
                // Load initial data for the form
                $data = [
                    'blooms_taxonomy' => sqlSelect("SELECT id, flag_name, bit_value, description FROM cognitive_preference_flags ORDER BY bit_value"),
                    'learning_styles' => sqlSelect("SELECT id, style_key, style_name, description, bit_value FROM learning_styles ORDER BY sort_order"),
                    'engagement_preferences' => sqlSelect("SELECT id, preference_key, preference_name, description, bit_value FROM engagement_preferences ORDER BY sort_order"),
                    'existing_preferences' => sqlSelect1("SELECT blooms_taxonomy_flags, complexity_level, learning_styles_flags, interaction_level, engagement_preferences_flags FROM user_cognitive_domain_preferences WHERE user_id = ?", 'i', [$userId])
                ];
                
                // If no existing preferences, set defaults
                if (!$data['existing_preferences']) {
                    $data['existing_preferences'] = [
                        'blooms_taxonomy_flags' => 0,
                        'complexity_level' => 3,
                        'learning_styles_flags' => 0,
                        'interaction_level' => 3,
                        'engagement_preferences_flags' => 0
                    ];
                }
                
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            default:
                throw new Exception('Invalid action');
        }
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new Exception('Invalid JSON input');
        }
        
        // Validate required fields
        $requiredFields = ['blooms_taxonomy', 'complexity_level', 'learning_styles', 'interaction_level', 'engagement_preferences'];
        foreach ($requiredFields as $field) {
            if (!isset($input[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Validate complexity_level and interaction_level are within 1-5 range
        if (!is_numeric($input['complexity_level']) || $input['complexity_level'] < 1 || $input['complexity_level'] > 5) {
            throw new Exception('Complexity level must be between 1 and 5');
        }
        
        if (!is_numeric($input['interaction_level']) || $input['interaction_level'] < 1 || $input['interaction_level'] > 5) {
            throw new Exception('Interaction level must be between 1 and 5');
        }
        
        // Calculate bit flags for each section
        $bloomsFlags = 0;
        if (is_array($input['blooms_taxonomy'])) {
            foreach ($input['blooms_taxonomy'] as $flagName) {
                $flag = sqlSelect1("SELECT bit_value FROM cognitive_preference_flags WHERE flag_name = ?", 's', [$flagName]);
                if ($flag) {
                    $bloomsFlags |= $flag['bit_value'];
                }
            }
        }
        
        $learningStylesFlags = 0;
        if (is_array($input['learning_styles'])) {
            foreach ($input['learning_styles'] as $styleKey) {
                $style = sqlSelect1("SELECT bit_value FROM learning_styles WHERE style_key = ?", 's', [$styleKey]);
                if ($style) {
                    $learningStylesFlags |= $style['bit_value'];
                }
            }
        }
        
        $engagementFlags = 0;
        if (is_array($input['engagement_preferences'])) {
            foreach ($input['engagement_preferences'] as $prefKey) {
                $preference = sqlSelect1("SELECT bit_value FROM engagement_preferences WHERE preference_key = ?", 's', [$prefKey]);
                if ($preference) {
                    $engagementFlags |= $preference['bit_value'];
                }
            }
        }
        
        // Validate that at least one option is selected in each section
        if ($bloomsFlags === 0) {
            throw new Exception('At least one Bloom\'s taxonomy level must be selected');
        }
        
        if ($learningStylesFlags === 0) {
            throw new Exception('At least one learning style must be selected');
        }
        
        if ($engagementFlags === 0) {
            throw new Exception('At least one engagement preference must be selected');
        }
        
        // Begin transaction for cognitive domain preferences save (preferences + profile completion)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            // Check if user preferences already exist
            $existingPrefs = sqlSelect1("SELECT id FROM user_cognitive_domain_preferences WHERE user_id = ?", 'i', [$userId]);
            
            if ($existingPrefs) {
                // Update existing preferences
                $affected = sqlQuery("UPDATE user_cognitive_domain_preferences SET 
                         blooms_taxonomy_flags = ?, 
                         complexity_level = ?, 
                         learning_styles_flags = ?, 
                         interaction_level = ?, 
                         engagement_preferences_flags = ?, 
                         updated_at = NOW() 
                         WHERE user_id = ?", 
                         'iiiiii', [$bloomsFlags, $input['complexity_level'], $learningStylesFlags, $input['interaction_level'], $engagementFlags, $userId]);
                
                if (!$affected) {
                    throw new Exception('Failed to update cognitive domain preferences');
                }
            } else {
                // Insert new preferences
                $insertId = sqlQuery("INSERT INTO user_cognitive_domain_preferences 
                         (user_id, blooms_taxonomy_flags, complexity_level, learning_styles_flags, interaction_level, engagement_preferences_flags, created_at, updated_at) 
                         VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())", 
                         'iiiiii', [$userId, $bloomsFlags, $input['complexity_level'], $learningStylesFlags, $input['interaction_level'], $engagementFlags]);
                
                if (!$insertId) {
                    throw new Exception('Failed to save cognitive domain preferences');
                }
            }
            
            // Update user profile completion percentage
            // Cognitive domain preferences is step 2 of 3 in onboarding
            if (function_exists('updateUserProfileCompletion')) {
                $newCompletion = updateUserProfileCompletion($userId, defined('PROFILE_STEP_COGNITIVE_DOMAINS') ? PROFILE_STEP_COGNITIVE_DOMAINS : 2);
                flog(LEVEL_DEBUG, "Updated profile completion for user $userId: cognitive domains step", 'profile');
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
            flog(LEVEL_INFO, "Cognitive domain preferences saved successfully for user $userId", 'preferences');
            echo json_encode(['success' => true, 'message' => 'Cognitive domain preferences saved successfully']);
            
        } catch (Exception $e) {
            // Rollback transaction on any error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Failed to save cognitive domain preferences for user $userId: " . $e->getMessage(), 'preferences');
            throw $e;
        }
        
    } else {
        throw new Exception('Method not allowed');
    }
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Cognitive Domain Preferences API Error: " . $e->getMessage());
    flog(LEVEL_ERROR, "Cognitive Domain Preferences API Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>