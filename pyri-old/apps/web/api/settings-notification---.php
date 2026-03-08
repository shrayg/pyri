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
        // Get user notification settings
        $settings = sqlSelect1("
            SELECT 
                reading_reminders_enabled,
                reading_frequency_id,
                reading_time,
                reading_days_flags,
                reflection_prompts_enabled,
                reflection_frequency_id,
                reflection_types_flags,
                reflection_delivery_time,
                insight_connections_enabled,
                insight_connection_threshold_id,
                insight_frequency_id,
                insight_delivery_time
            FROM user_notification_settings 
            WHERE user_id = ?", 'i', [$userId]);
        
        if (!$settings) {
            // Create default settings if none exist
            sqlQuery("
                INSERT INTO user_notification_settings 
                (user_id, reading_reminders_enabled, reading_frequency_id, reading_time, reading_days_flags, 
                 reflection_prompts_enabled, reflection_frequency_id, reflection_types_flags, reflection_delivery_time,
                 insight_connections_enabled, insight_connection_threshold_id, insight_frequency_id, insight_delivery_time)
                VALUES (?, TRUE, 1, '19:00:00', 31, TRUE, 1, 7, '20:00:00', FALSE, 2, 2, '09:00:00')",
                'i', [$userId]);
            
            // Get the newly created settings
            $settings = sqlSelect1("
                SELECT 
                    reading_reminders_enabled,
                    reading_frequency_id,
                    reading_time,
                    reading_days_flags,
                    reflection_prompts_enabled,
                    reflection_frequency_id,
                    reflection_types_flags,
                    reflection_delivery_time,
                    insight_connections_enabled,
                    insight_connection_threshold_id,
                    insight_frequency_id,
                    insight_delivery_time
                FROM user_notification_settings 
                WHERE user_id = ?", 'i', [$userId]);
        }
        
        // Get lookup data for dropdowns
        $reminderFrequencies = sqlSelect("SELECT id, frequency_key, frequency_name, description FROM reminder_frequencies ORDER BY sort_order");
        $promptFrequencies = sqlSelect("SELECT id, frequency_key, frequency_name, description, frequency_value FROM prompt_frequencies ORDER BY sort_order");
        $insightFrequencies = sqlSelect("SELECT id, frequency_key, frequency_name, description FROM insight_frequencies ORDER BY sort_order");
        $connectionThresholds = sqlSelect("SELECT id, threshold_key, threshold_name, description, threshold_value FROM connection_thresholds ORDER BY sort_order");
        $weekDays = sqlSelect("SELECT id, day_key, day_name, bit_value, short_name FROM week_days_flags ORDER BY sort_order");
        $promptTypes = sqlSelect("SELECT id, type_key, type_name, description, bit_value FROM reflection_prompt_types ORDER BY sort_order");
        
        $response = array(
            'settings' => array(
                'readingReminders' => array(
                    'enabled' => (bool)$settings['reading_reminders_enabled'],
                    'frequencyId' => (int)$settings['reading_frequency_id'],
                    'time' => $settings['reading_time'],
                    'daysFlags' => (int)$settings['reading_days_flags']
                ),
                'reflectionPrompts' => array(
                    'enabled' => (bool)$settings['reflection_prompts_enabled'],
                    'frequencyId' => (int)$settings['reflection_frequency_id'],
                    'typesFlags' => (int)$settings['reflection_types_flags'],
                    'deliveryTime' => $settings['reflection_delivery_time']
                ),
                'insightConnections' => array(
                    'enabled' => (bool)$settings['insight_connections_enabled'],
                    'thresholdId' => (int)$settings['insight_connection_threshold_id'],
                    'frequencyId' => (int)$settings['insight_frequency_id'],
                    'deliveryTime' => $settings['insight_delivery_time']
                )
            ),
            'options' => array(
                'reminderFrequencies' => $reminderFrequencies,
                'promptFrequencies' => $promptFrequencies,
                'insightFrequencies' => $insightFrequencies,
                'connectionThresholds' => $connectionThresholds,
                'weekDays' => $weekDays,
                'promptTypes' => $promptTypes
            ),
            'constants' => array(
                'weekDaysBits' => array(
                    'monday' => 1,
                    'tuesday' => 2,
                    'wednesday' => 4,
                    'thursday' => 8,
                    'friday' => 16,
                    'saturday' => 32,
                    'sunday' => 64
                ),
                'promptTypesBits' => array(
                    'questions' => 1,
                    'insights' => 2,
                    'challenges' => 4
                )
            )
        );

        // Log the API request
        if (defined('DEBUG') && DEBUG) {
            flog(LEVEL_DEBUG, 'API Request: GET /api/settings-notification - User ID: ' . $userId, 'API');
        }

        http_response_code(200);
        echo json_encode($response);
        
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Update notification settings
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input) {
            throw new Exception('Invalid JSON input');
        }
        
        $errors = array();
        
        // Validate required fields and data types
        if (!isset($input['readingReminders']['enabled'])) {
            $errors[] = array('field' => 'readingReminders.enabled', 'message' => 'Reading reminders enabled flag is required');
        }
        
        if (!isset($input['readingReminders']['frequencyId']) || !is_numeric($input['readingReminders']['frequencyId'])) {
            $errors[] = array('field' => 'readingReminders.frequencyId', 'message' => 'Valid reading frequency is required');
        }
        
        if (!isset($input['readingReminders']['time']) || !preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $input['readingReminders']['time'])) {
            $errors[] = array('field' => 'readingReminders.time', 'message' => 'Valid time format (HH:MM) is required');
        }
        
        if (!isset($input['readingReminders']['daysFlags']) || !is_numeric($input['readingReminders']['daysFlags'])) {
            $errors[] = array('field' => 'readingReminders.daysFlags', 'message' => 'Valid days selection is required');
        }
        
        // Validate reflection prompts
        if (!isset($input['reflectionPrompts']['enabled'])) {
            $errors[] = array('field' => 'reflectionPrompts.enabled', 'message' => 'Reflection prompts enabled flag is required');
        }
        
        if (!isset($input['reflectionPrompts']['frequencyId']) || !is_numeric($input['reflectionPrompts']['frequencyId'])) {
            $errors[] = array('field' => 'reflectionPrompts.frequencyId', 'message' => 'Valid reflection frequency is required');
        }
        
        if (!isset($input['reflectionPrompts']['typesFlags']) || !is_numeric($input['reflectionPrompts']['typesFlags'])) {
            $errors[] = array('field' => 'reflectionPrompts.typesFlags', 'message' => 'Valid prompt types selection is required');
        }
        
        if (!isset($input['reflectionPrompts']['deliveryTime']) || !preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $input['reflectionPrompts']['deliveryTime'])) {
            $errors[] = array('field' => 'reflectionPrompts.deliveryTime', 'message' => 'Valid delivery time format (HH:MM) is required');
        }
        
        // Validate insight connections
        if (!isset($input['insightConnections']['enabled'])) {
            $errors[] = array('field' => 'insightConnections.enabled', 'message' => 'Insight connections enabled flag is required');
        }
        
        if (!isset($input['insightConnections']['thresholdId']) || !is_numeric($input['insightConnections']['thresholdId'])) {
            $errors[] = array('field' => 'insightConnections.thresholdId', 'message' => 'Valid connection threshold is required');
        }
        
        if (!isset($input['insightConnections']['frequencyId']) || !is_numeric($input['insightConnections']['frequencyId'])) {
            $errors[] = array('field' => 'insightConnections.frequencyId', 'message' => 'Valid insight frequency is required');
        }
        
        if (!isset($input['insightConnections']['deliveryTime']) || !preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $input['insightConnections']['deliveryTime'])) {
            $errors[] = array('field' => 'insightConnections.deliveryTime', 'message' => 'Valid delivery time format (HH:MM) is required');
        }
        
        // Validate foreign key references
        if (empty($errors)) {
            // Check if frequency IDs exist
            $validFreq = sqlSelect1("SELECT id FROM reminder_frequencies WHERE id = ?", 'i', [$input['readingReminders']['frequencyId']]);
            if (!$validFreq) {
                $errors[] = array('field' => 'readingReminders.frequencyId', 'message' => 'Invalid reading frequency selected');
            }
            
            $validPromptFreq = sqlSelect1("SELECT id FROM prompt_frequencies WHERE id = ?", 'i', [$input['reflectionPrompts']['frequencyId']]);
            if (!$validPromptFreq) {
                $errors[] = array('field' => 'reflectionPrompts.frequencyId', 'message' => 'Invalid reflection frequency selected');
            }
            
            $validInsightFreq = sqlSelect1("SELECT id FROM insight_frequencies WHERE id = ?", 'i', [$input['insightConnections']['frequencyId']]);
            if (!$validInsightFreq) {
                $errors[] = array('field' => 'insightConnections.frequencyId', 'message' => 'Invalid insight frequency selected');
            }
            
            $validThreshold = sqlSelect1("SELECT id FROM connection_thresholds WHERE id = ?", 'i', [$input['insightConnections']['thresholdId']]);
            if (!$validThreshold) {
                $errors[] = array('field' => 'insightConnections.thresholdId', 'message' => 'Invalid connection threshold selected');
            }
        }
        
        if (!empty($errors)) {
            http_response_code(400);
            echo json_encode(array(
                'error' => 'Validation failed',
                'errors' => $errors
            ));
            return;
        }
        
        // Check if settings exist for this user
        $existingSettings = sqlSelect1("SELECT user_id FROM user_notification_settings WHERE user_id = ?", 'i', [$userId]);
        
        if ($existingSettings) {
            // Update existing settings
            sqlQuery("
                UPDATE user_notification_settings SET 
                    reading_reminders_enabled = ?,
                    reading_frequency_id = ?,
                    reading_time = ?,
                    reading_days_flags = ?,
                    reflection_prompts_enabled = ?,
                    reflection_frequency_id = ?,
                    reflection_types_flags = ?,
                    reflection_delivery_time = ?,
                    insight_connections_enabled = ?,
                    insight_connection_threshold_id = ?,
                    insight_frequency_id = ?,
                    insight_delivery_time = ?
                WHERE user_id = ?",
                'iisiiiisiiisi', [
                    (bool)$input['readingReminders']['enabled'],
                    (int)$input['readingReminders']['frequencyId'],
                    $input['readingReminders']['time'],
                    (int)$input['readingReminders']['daysFlags'],
                    (bool)$input['reflectionPrompts']['enabled'],
                    (int)$input['reflectionPrompts']['frequencyId'],
                    (int)$input['reflectionPrompts']['typesFlags'],
                    $input['reflectionPrompts']['deliveryTime'],
                    (bool)$input['insightConnections']['enabled'],
                    (int)$input['insightConnections']['thresholdId'],
                    (int)$input['insightConnections']['frequencyId'],
                    $input['insightConnections']['deliveryTime'],
                    $userId
                ]);
        } else {
            // Insert new settings
            sqlQuery("
                INSERT INTO user_notification_settings 
                (user_id, reading_reminders_enabled, reading_frequency_id, reading_time, reading_days_flags,
                 reflection_prompts_enabled, reflection_frequency_id, reflection_types_flags, reflection_delivery_time,
                 insight_connections_enabled, insight_connection_threshold_id, insight_frequency_id, insight_delivery_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                'iiisiiiisiiis', [
                    $userId,
                    (bool)$input['readingReminders']['enabled'],
                    (int)$input['readingReminders']['frequencyId'],
                    $input['readingReminders']['time'],
                    (int)$input['readingReminders']['daysFlags'],
                    (bool)$input['reflectionPrompts']['enabled'],
                    (int)$input['reflectionPrompts']['frequencyId'],
                    (int)$input['reflectionPrompts']['typesFlags'],
                    $input['reflectionPrompts']['deliveryTime'],
                    (bool)$input['insightConnections']['enabled'],
                    (int)$input['insightConnections']['thresholdId'],
                    (int)$input['insightConnections']['frequencyId'],
                    $input['insightConnections']['deliveryTime']
                ]);
        }
        
        // Log the action
        if (defined('DEBUG') && DEBUG) {
            flog(LEVEL_DEBUG, 'API Request: POST /api/settings-notification - Notification settings updated for User ID: ' . $userId, 'API');
        }
        
        http_response_code(200);
        echo json_encode(array(
            'success' => true,
            'message' => 'Notification settings updated successfully'
        ));
        
    } else {
        throw new Exception('Method not allowed');
    }

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in settings-notification: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'error' => 'Internal server error',
        'message' => 'Could not process request'
    ));
}
?>