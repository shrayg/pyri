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
                    'personality_traits' => sqlSelect("SELECT id, trait_key, trait_name, description, bit_value FROM ai_companion_personality_traits ORDER BY sort_order"),
                    'interaction_methods' => sqlSelect("SELECT id, method_key, method_name, description, bit_value FROM ai_companion_interaction_methods ORDER BY sort_order"),
                    'learning_support_types' => sqlSelect("SELECT id, type_key, type_name, description, bit_value FROM ai_companion_learning_support_types ORDER BY sort_order"),
                    'existing_preferences' => sqlSelect1("SELECT personality_traits_flags, formality_level, interaction_methods_flags, proactivity_level, learning_support_types_flags, detail_level FROM user_ai_companion_preferences WHERE user_id = ?", 'i', [$userId])
                ];
                
                // If no existing preferences, set defaults
                if (!$data['existing_preferences']) {
                    $data['existing_preferences'] = [
                        'personality_traits_flags' => 1, // Default to 'friendly'
                        'formality_level' => 3,
                        'interaction_methods_flags' => 1, // Default to 'text_chat'
                        'proactivity_level' => 3,
                        'learning_support_types_flags' => 1, // Default to 'explanations'
                        'detail_level' => 3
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
        $requiredFields = ['personality_traits', 'formality_level', 'interaction_methods', 'proactivity_level', 'learning_support_types', 'detail_level'];
        foreach ($requiredFields as $field) {
            if (!isset($input[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Validate levels are within 1-5 range
        $levelFields = ['formality_level', 'proactivity_level', 'detail_level'];
        foreach ($levelFields as $field) {
            if (!is_numeric($input[$field]) || $input[$field] < 1 || $input[$field] > 5) {
                throw new Exception("$field must be between 1 and 5");
            }
        }
        
        // Calculate bit flags for each section
        $personalityFlags = 0;
        if (is_array($input['personality_traits'])) {
            foreach ($input['personality_traits'] as $traitKey) {
                $trait = sqlSelect1("SELECT bit_value FROM ai_companion_personality_traits WHERE trait_key = ?", 's', [$traitKey]);
                if ($trait) {
                    $personalityFlags |= $trait['bit_value'];
                }
            }
        }
        
        $interactionMethodsFlags = 0;
        if (is_array($input['interaction_methods'])) {
            foreach ($input['interaction_methods'] as $methodKey) {
                $method = sqlSelect1("SELECT bit_value FROM ai_companion_interaction_methods WHERE method_key = ?", 's', [$methodKey]);
                if ($method) {
                    $interactionMethodsFlags |= $method['bit_value'];
                }
            }
        }
        
        $learningSupportFlags = 0;
        if (is_array($input['learning_support_types'])) {
            foreach ($input['learning_support_types'] as $typeKey) {
                $type = sqlSelect1("SELECT bit_value FROM ai_companion_learning_support_types WHERE type_key = ?", 's', [$typeKey]);
                if ($type) {
                    $learningSupportFlags |= $type['bit_value'];
                }
            }
        }
        
        // Validate that at least one option is selected in each section
        if ($personalityFlags === 0) {
            throw new Exception('At least one personality trait must be selected');
        }
        
        if ($interactionMethodsFlags === 0) {
            throw new Exception('At least one interaction method must be selected');
        }
        
        if ($learningSupportFlags === 0) {
            throw new Exception('At least one learning support type must be selected');
        }
        
        // Begin transaction for AI companion setup (preferences + profile completion)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            // Check if user preferences already exist
            $existingPrefs = sqlSelect1("SELECT id FROM user_ai_companion_preferences WHERE user_id = ?", 'i', [$userId]);
            
            if ($existingPrefs) {
                // Update existing preferences
                $affected = sqlQuery("UPDATE user_ai_companion_preferences SET 
                         personality_traits_flags = ?, 
                         formality_level = ?, 
                         interaction_methods_flags = ?, 
                         proactivity_level = ?, 
                         learning_support_types_flags = ?, 
                         detail_level = ?, 
                         updated_at = NOW() 
                         WHERE user_id = ?", 
                         'iiiiiii', [$personalityFlags, $input['formality_level'], $interactionMethodsFlags, $input['proactivity_level'], $learningSupportFlags, $input['detail_level'], $userId]);
                
                if (!$affected) {
                    throw new Exception('Failed to update AI companion preferences');
                }
            } else {
                // Insert new preferences
                $insertId = sqlQuery("INSERT INTO user_ai_companion_preferences 
                         (user_id, personality_traits_flags, formality_level, interaction_methods_flags, proactivity_level, learning_support_types_flags, detail_level, created_at, updated_at) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())", 
                         'iiiiiii', [$userId, $personalityFlags, $input['formality_level'], $interactionMethodsFlags, $input['proactivity_level'], $learningSupportFlags, $input['detail_level']]);
                
                if (!$insertId) {
                    throw new Exception('Failed to save AI companion preferences');
                }
            }
            
            // Update user profile completion percentage
            // AI companion setup is step 3 of 3 (final step) in onboarding
            if (function_exists('updateUserProfileCompletion')) {
                $newCompletion = updateUserProfileCompletion($userId, defined('PROFILE_STEP_FINAL_SETUP') ? PROFILE_STEP_FINAL_SETUP : 3);
                flog(LEVEL_DEBUG, "Updated profile completion for user $userId: AI companion setup step (final)", 'profile');
                
                // If this is 100% completion, log milestone achievement
                if ($newCompletion >= 100) {
                    flog(LEVEL_INFO, "User $userId completed full profile setup (100%)", 'onboarding');
                }
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
            flog(LEVEL_INFO, "AI companion preferences saved successfully for user $userId", 'preferences');
            echo json_encode([
                'success' => true, 
                'message' => 'AI companion preferences saved successfully',
                'profile_completion' => $newCompletion ?? null
            ]);
            
        } catch (Exception $e) {
            // Rollback transaction on any error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Failed to save AI companion preferences for user $userId: " . $e->getMessage(), 'preferences');
            throw $e;
        }
        
    } else {
        throw new Exception('Method not allowed');
    }
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "AI Companion Setup API Error: " . $e->getMessage());
    flog(LEVEL_ERROR, "AI Companion Setup API Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>