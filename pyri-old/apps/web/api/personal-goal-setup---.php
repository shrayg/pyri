<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $action = $_GET['action'] ?? 'load';
        
        switch ($action) {
            case 'load':
                // Load initial data for the form
                $data = [
                    'goal_types' => [
                        'reading' => sqlSelect("SELECT id, type_key, type_name, description FROM goal_types WHERE category = 'reading' AND is_active = 1 ORDER BY sort_order"),
                        'writing' => sqlSelect("SELECT id, type_key, type_name, description FROM goal_types WHERE category = 'writing' AND is_active = 1 ORDER BY sort_order")
                    ],
                    'periods' => sqlSelect("SELECT id, period_key, period_name, description FROM goal_periods WHERE is_active = 1 ORDER BY sort_order"),
                    'default_domains' => sqlSelect("SELECT id, domain_name, domain_icon, description FROM default_intellectual_domains WHERE is_active = 1 ORDER BY sort_order"),
                    'user_domains' => sqlSelect("SELECT domain_name, is_default, is_selected FROM user_intellectual_domains WHERE user_id = ? ORDER BY is_default DESC, domain_name", 'i', [$userId]),
                    'existing_goals' => [
                        'reading' => sqlSelect("SELECT ug.goal_type_id, ug.period_id, ug.target_value, ug.pace_level, gt.type_name, gp.period_name FROM user_goals ug JOIN goal_types gt ON ug.goal_type_id = gt.id JOIN goal_periods gp ON ug.period_id = gp.id WHERE ug.user_id = ? AND gt.category = 'reading' ORDER BY ug.updated_at DESC LIMIT 1", 'i', [$userId]),
                        'writing' => sqlSelect("SELECT ug.goal_type_id, ug.period_id, ug.target_value, ug.prompts_frequency, gt.type_name, gp.period_name FROM user_goals ug JOIN goal_types gt ON ug.goal_type_id = gt.id JOIN goal_periods gp ON ug.period_id = gp.id WHERE ug.user_id = ? AND gt.category = 'writing' ORDER BY ug.updated_at DESC LIMIT 1", 'i', [$userId])
                    ]
                ];
                
                echo json_encode(['success' => true, 'data' => $data]);
                break;
                
            case 'targets':
                // Get realistic target values based on goal type and period
                $goalTypeId = $_GET['goal_type_id'] ?? 0;
                $periodId = $_GET['period_id'] ?? 0;
                
                if (!$goalTypeId || !$periodId) {
                    throw new Exception('Goal type and period are required');
                }
                
                $goalType = sqlSelect1("SELECT type_key, category FROM goal_types WHERE id = ?", 'i', [$goalTypeId]);
                $period = sqlSelect1("SELECT period_key FROM goal_periods WHERE id = ?", 'i', [$periodId]);
                
                if (!$goalType || !$period) {
                    throw new Exception('Invalid goal type or period');
                }
                
                $targets = getRealisticTargets($goalType['type_key'], $period['period_key']);
                echo json_encode(['success' => true, 'targets' => $targets]);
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
        $requiredFields = ['reading_goals', 'writing_goals', 'domains'];
        foreach ($requiredFields as $field) {
            if (!isset($input[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Begin transaction for personal goals setup (goals + domains + profile completion)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            $savedGoals = 0;
            $savedDomains = 0;
            
            // Process reading goals with validation
            foreach ($input['reading_goals'] as $goal) {
                if (!empty($goal['goal_type_id']) && !empty($goal['period_id']) && !empty($goal['target_value'])) {
                    // Validate goal type and period
                    $goalType = sqlSelect1("SELECT category FROM goal_types WHERE id = ? AND category = 'reading'", 'i', [$goal['goal_type_id']]);
                    if (!$goalType) {
                        throw new Exception('Invalid reading goal type: ' . $goal['goal_type_id']);
                    }
                    
                    $period = sqlSelect1("SELECT id FROM goal_periods WHERE id = ?", 'i', [$goal['period_id']]);
                    if (!$period) {
                        throw new Exception('Invalid goal period: ' . $goal['period_id']);
                    }
                    
                    // Validate target value is reasonable
                    if ($goal['target_value'] <= 0 || $goal['target_value'] > 1000000) {
                        throw new Exception('Invalid target value: ' . $goal['target_value']);
                    }
                    
                    // Insert or update goal
                    $existingGoal = sqlSelect1("SELECT id FROM user_goals WHERE user_id = ? AND goal_type_id = ? AND period_id = ?", 'iii', [$userId, $goal['goal_type_id'], $goal['period_id']]);
                    
                    if ($existingGoal) {
                        $affected = sqlQuery("UPDATE user_goals SET target_value = ?, pace_level = ?, updated_at = NOW() WHERE id = ?", 
                                'iii', [$goal['target_value'], $goal['pace_level'] ?? 3, $existingGoal['id']]);
                        if ($affected) $savedGoals++;
                    } else {
                        $insertId = sqlQuery("INSERT INTO user_goals (user_id, goal_type_id, period_id, target_value, pace_level, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())", 
                                'iiiii', [$userId, $goal['goal_type_id'], $goal['period_id'], $goal['target_value'], $goal['pace_level'] ?? 3]);
                        if ($insertId) $savedGoals++;
                    }
                }
            }
            
            // Process writing goals with validation
            foreach ($input['writing_goals'] as $goal) {
                if (!empty($goal['goal_type_id']) && !empty($goal['period_id']) && !empty($goal['target_value'])) {
                    // Validate goal type and period
                    $goalType = sqlSelect1("SELECT category FROM goal_types WHERE id = ? AND category = 'writing'", 'i', [$goal['goal_type_id']]);
                    if (!$goalType) {
                        throw new Exception('Invalid writing goal type: ' . $goal['goal_type_id']);
                    }
                    
                    $period = sqlSelect1("SELECT id FROM goal_periods WHERE id = ?", 'i', [$goal['period_id']]);
                    if (!$period) {
                        throw new Exception('Invalid goal period: ' . $goal['period_id']);
                    }
                    
                    // Validate target value is reasonable
                    if ($goal['target_value'] <= 0 || $goal['target_value'] > 1000000) {
                        throw new Exception('Invalid target value: ' . $goal['target_value']);
                    }
                    
                    // Insert or update goal
                    $existingGoal = sqlSelect1("SELECT id FROM user_goals WHERE user_id = ? AND goal_type_id = ? AND period_id = ?", 'iii', [$userId, $goal['goal_type_id'], $goal['period_id']]);
                    
                    if ($existingGoal) {
                        $affected = sqlQuery("UPDATE user_goals SET target_value = ?, prompts_frequency = ?, updated_at = NOW() WHERE id = ?", 
                                'iii', [$goal['target_value'], $goal['prompts_frequency'] ?? 2, $existingGoal['id']]);
                        if ($affected) $savedGoals++;
                    } else {
                        $insertId = sqlQuery("INSERT INTO user_goals (user_id, goal_type_id, period_id, target_value, prompts_frequency, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())", 
                                'iiiii', [$userId, $goal['goal_type_id'], $goal['period_id'], $goal['target_value'], $goal['prompts_frequency'] ?? 2]);
                        if ($insertId) $savedGoals++;
                    }
                }
            }
            
            // Process intellectual domains with validation
            if (!empty($input['domains']) && is_array($input['domains'])) {
                // First, deselect all existing domains for this user
                sqlQuery("UPDATE user_intellectual_domains SET is_selected = 0, updated_at = NOW() WHERE user_id = ?", 'i', [$userId]);
                
                // Then select the chosen domains
                foreach ($input['domains'] as $domain) {
                    if (!empty($domain['domain_name']) && is_string($domain['domain_name'])) {
                        // Sanitize domain name
                        $domainName = trim($domain['domain_name']);
                        if (strlen($domainName) > 100) {
                            throw new Exception('Domain name too long: ' . $domainName);
                        }
                        
                        // Check if domain already exists for user
                        $existingDomain = sqlSelect1("SELECT id FROM user_intellectual_domains WHERE user_id = ? AND domain_name = ?", 'is', [$userId, $domainName]);
                        
                        if ($existingDomain) {
                            // Update existing domain
                            $affected = sqlQuery("UPDATE user_intellectual_domains SET is_selected = 1, updated_at = NOW() WHERE id = ?", 'i', [$existingDomain['id']]);
                            if ($affected) $savedDomains++;
                        } else {
                            // Insert new domain
                            $isDefault = sqlSelect1("SELECT id FROM default_intellectual_domains WHERE domain_name = ?", 's', [$domainName]) ? 1 : 0;
                            $insertId = sqlQuery("INSERT INTO user_intellectual_domains (user_id, domain_name, is_default, is_selected, created_at, updated_at) VALUES (?, ?, ?, 1, NOW(), NOW())", 
                                    'isi', [$userId, $domainName, $isDefault]);
                            if ($insertId) $savedDomains++;
                        }
                    }
                }
            }
            
            // Validate that at least one goal was saved
            if ($savedGoals === 0) {
                throw new Exception('No valid goals were provided or saved');
            }
            
            // Update user profile completion percentage
            // Personal goals setup is step 1 of 3 in onboarding
            if (function_exists('updateUserProfileCompletion')) {
                $newCompletion = updateUserProfileCompletion($userId, defined('PROFILE_STEP_PERSONAL_GOALS') ? PROFILE_STEP_PERSONAL_GOALS : 1);
                flog(LEVEL_DEBUG, "Updated profile completion for user $userId: personal goals step", 'profile');
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
            flog(LEVEL_INFO, "Personal goals setup completed for user $userId: $savedGoals goals, $savedDomains domains", 'goals');
            echo json_encode(['success' => true, 'message' => 'Goals saved successfully', 'stats' => ['goals' => $savedGoals, 'domains' => $savedDomains]]);
            
        } catch (Exception $e) {
            // Rollback transaction on any error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Failed to save personal goals for user $userId: " . $e->getMessage(), 'goals');
            throw $e;
        }
        
    } else {
        throw new Exception('Method not allowed');
    }
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Personal Goal Setup API Error: " . $e->getMessage());
    flog(LEVEL_ERROR, "Personal Goal Setup API Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function getRealisticTargets($goalType, $period) {
    $targets = [];
    
    switch ($goalType) {
        case 'books_read':
            switch ($period) {
                case 'daily': $targets = ['min' => 1, 'max' => 3, 'default' => 1]; break;
                case 'weekly': $targets = ['min' => 1, 'max' => 5, 'default' => 2]; break;
                case 'monthly': $targets = ['min' => 1, 'max' => 10, 'default' => 4]; break;
                case 'yearly': $targets = ['min' => 5, 'max' => 100, 'default' => 24]; break;
            }
            break;
            
        case 'pages_read':
            switch ($period) {
                case 'daily': $targets = ['min' => 10, 'max' => 100, 'default' => 30]; break;
                case 'weekly': $targets = ['min' => 50, 'max' => 500, 'default' => 200]; break;
                case 'monthly': $targets = ['min' => 200, 'max' => 2000, 'default' => 800]; break;
                case 'yearly': $targets = ['min' => 2000, 'max' => 20000, 'default' => 10000]; break;
            }
            break;
            
        case 'reading_minutes':
            switch ($period) {
                case 'daily': $targets = ['min' => 15, 'max' => 240, 'default' => 60]; break;
                case 'weekly': $targets = ['min' => 60, 'max' => 1200, 'default' => 300]; break;
                case 'monthly': $targets = ['min' => 300, 'max' => 5000, 'default' => 1200]; break;
                case 'yearly': $targets = ['min' => 3000, 'max' => 50000, 'default' => 15000]; break;
            }
            break;
            
        case 'writing_sessions':
            switch ($period) {
                case 'daily': $targets = ['min' => 1, 'max' => 5, 'default' => 1]; break;
                case 'weekly': $targets = ['min' => 1, 'max' => 14, 'default' => 5]; break;
                case 'monthly': $targets = ['min' => 5, 'max' => 31, 'default' => 20]; break;
                case 'yearly': $targets = ['min' => 50, 'max' => 365, 'default' => 200]; break;
            }
            break;
            
        case 'writing_words':
            switch ($period) {
                case 'daily': $targets = ['min' => 100, 'max' => 2000, 'default' => 500]; break;
                case 'weekly': $targets = ['min' => 500, 'max' => 10000, 'default' => 2500]; break;
                case 'monthly': $targets = ['min' => 2000, 'max' => 40000, 'default' => 10000]; break;
                case 'yearly': $targets = ['min' => 20000, 'max' => 400000, 'default' => 100000]; break;
            }
            break;
            
        case 'writing_minutes':
            switch ($period) {
                case 'daily': $targets = ['min' => 15, 'max' => 180, 'default' => 45]; break;
                case 'weekly': $targets = ['min' => 60, 'max' => 840, 'default' => 240]; break;
                case 'monthly': $targets = ['min' => 300, 'max' => 3600, 'default' => 1000]; break;
                case 'yearly': $targets = ['min' => 3000, 'max' => 43200, 'default' => 12000]; break;
            }
            break;
            
        default:
            $targets = ['min' => 1, 'max' => 10, 'default' => 5];
    }
    
    return $targets;
}
?>