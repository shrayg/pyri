<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get AI companion settings and reference data
        
        // Get user's current settings
        $userSettings = sqlSelect1("
            SELECT 
                interaction_style_id,
                proactivity_level_id,
                knowledge_areas_flags
            FROM user_ai_companion_settings 
            WHERE user_id = ?", 'i', [$userId]);
        
        // Get interaction styles
        $interactionStyles = sqlSelect("
            SELECT id, style_key, style_name, description, example_text
            FROM ai_interaction_styles 
            WHERE is_active = 1 
            ORDER BY sort_order ASC");
        
        // Get proactivity levels
        $proactivityLevels = sqlSelect("
            SELECT id, level_key, level_name, description
            FROM ai_proactivity_levels 
            WHERE is_active = 1 
            ORDER BY sort_order ASC");
        
        // Get knowledge areas
        $knowledgeAreas = sqlSelect("
            SELECT id, area_key, area_name, description, bit_position
            FROM ai_knowledge_areas 
            WHERE is_active = 1 
            ORDER BY sort_order ASC");
        
        // Prepare response
        $response = [
            'success' => true,
            'settings' => $userSettings ?: [
                'interaction_style_id' => null,
                'proactivity_level_id' => null,
                'knowledge_areas_flags' => 0
            ],
            'interactionStyles' => array_map(function($style) {
                return [
                    'id' => (int)$style['id'],
                    'key' => $style['style_key'],
                    'name' => $style['style_name'],
                    'description' => $style['description'],
                    'example' => $style['example_text']
                ];
            }, $interactionStyles),
            'proactivityLevels' => array_map(function($level) {
                return [
                    'id' => (int)$level['id'],
                    'key' => $level['level_key'],
                    'name' => $level['level_name'],
                    'description' => $level['description']
                ];
            }, $proactivityLevels),
            'knowledgeAreas' => array_map(function($area) {
                return [
                    'id' => (int)$area['id'],
                    'key' => $area['area_key'],
                    'name' => $area['area_name'],
                    'description' => $area['description'],
                    'bitPosition' => (int)$area['bit_position']
                ];
            }, $knowledgeAreas)
        ];
        
        echo json_encode($response);
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Save AI companion settings
        
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid JSON input']);
            exit();
        }
        
        // Validate input
        $interactionStyleId = isset($input['interaction_style_id']) ? (int)$input['interaction_style_id'] : null;
        $proactivityLevelId = isset($input['proactivity_level_id']) ? (int)$input['proactivity_level_id'] : null;
        $knowledgeAreasFlags = isset($input['knowledge_areas_flags']) ? (int)$input['knowledge_areas_flags'] : 0;
        
        // Validate interaction style exists
        if ($interactionStyleId) {
            $styleExists = sqlSelect1("SELECT id FROM ai_interaction_styles WHERE id = ? AND is_active = 1", 'i', [$interactionStyleId]);
            if (!$styleExists) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid interaction style']);
                exit();
            }
        }
        
        // Validate proactivity level exists
        if ($proactivityLevelId) {
            $levelExists = sqlSelect1("SELECT id FROM ai_proactivity_levels WHERE id = ? AND is_active = 1", 'i', [$proactivityLevelId]);
            if (!$levelExists) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid proactivity level']);
                exit();
            }
        }
        
        // Check if user settings already exist
        $existingSettings = sqlSelect1("SELECT id FROM user_ai_companion_settings WHERE user_id = ?", 'i', [$userId]);
        
        if ($existingSettings) {
            // Update existing settings
            sqlQuery("
                UPDATE user_ai_companion_settings 
                SET interaction_style_id = ?, 
                    proactivity_level_id = ?, 
                    knowledge_areas_flags = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE user_id = ?", 
                'iiii', 
                [$interactionStyleId, $proactivityLevelId, $knowledgeAreasFlags, $userId]
            );
        } else {
            // Insert new settings
            sqlQuery("
                INSERT INTO user_ai_companion_settings 
                (user_id, interaction_style_id, proactivity_level_id, knowledge_areas_flags) 
                VALUES (?, ?, ?, ?)", 
                'iiii', 
                [$userId, $interactionStyleId, $proactivityLevelId, $knowledgeAreasFlags]
            );
        }

        // Note: Chat microservice sync is handled by the onboarding endpoint
        // The frontend always calls both endpoints when saving from settings page:
        // 1. This endpoint saves interaction_style_id and proactivity_level_id
        // 2. Onboarding endpoint saves user_intellectual_domains AND triggers sync
        // This avoids duplicate sync calls while ensuring all data is synchronized

        echo json_encode([
            'success' => true,
            'message' => 'AI companion settings saved successfully'
        ]);

    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Internal server error: ' . $e->getMessage()
    ]);
}
?>