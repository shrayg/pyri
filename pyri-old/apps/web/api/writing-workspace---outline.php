<?php
/**
 * Writing Workspace Outline API
 * Handles CRUD operations for document outlines
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

require_once '../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';
require_once './shared/writing-workspace-validation.inc.php';

/**
 * Main request handler
 */
function handleOutlineRequest() {
    global $dblink;
    
    try {
        // Validate authentication
        $user_id = JWTAuth::requireAuth();
        
        // Get action parameter
        $action = $_GET['action'] ?? '';
        
        switch ($_SERVER['REQUEST_METHOD']) {
            case 'GET':
                handleGetOutline($user_id);
                break;
            case 'POST':
                handleSaveOutline($user_id);
                break;
            case 'PUT':
                handleUpdateOutlineItem($user_id);
                break;
            case 'DELETE':
                handleDeleteOutlineItem($user_id);
                break;
            default:
                http_response_code(405);
                echo json_encode(['error' => 'Method not allowed']);
        }
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Outline API error: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Internal server error']);
    }
}

/**
 * Get outline for a project
 */
function handleGetOutline($user_id) {
    global $dblink;
    
    try {
        $params = validateApiParameters(['project_id']);
        $project_id = intval($params['project_id']);
        
        // Verify project ownership
        if (!verifyProjectOwnership($project_id, $user_id)) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Get outline items
        $sql = "SELECT outline_item_id as id, title, description, level, type, sort_order, 
                       is_auto_generated, content_selector, updated_at
                FROM writing_project_outlines 
                WHERE project_id = ? AND deleted_at IS NULL 
                ORDER BY sort_order ASC, created_at ASC";
        
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $project_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $outline = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $row['level'] = intval($row['level']);
            $row['sort_order'] = intval($row['sort_order']);
            $row['is_auto_generated'] = (bool) $row['is_auto_generated'];
            $outline[] = $row;
        }
        
        echo json_encode([
            'outline' => $outline,
            'last_updated' => date('c')
        ]);
        
        flog(LEVEL_INFO, "Outline retrieved for project $project_id", 'api');
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Get outline error: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to get outline']);
    }
}

/**
 * Save complete outline for a project
 */
function handleSaveOutline($user_id) {
    global $dblink;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['project_id']) || !isset($input['outline'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing required fields']);
            return;
        }
        
        $project_id = intval($input['project_id']);
        $outline = $input['outline'];
        $merge_mode = $input['merge_mode'] ?? 'replace';
        
        // Verify project ownership
        if (!verifyProjectOwnership($project_id, $user_id)) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Use transaction for atomicity
        $result = executeInTransaction(function() use ($dblink, $project_id, $outline, $merge_mode) {
            
            // Handle different merge modes
            if ($merge_mode === 'replace') {
                // Soft delete existing outline items
                $delete_sql = "UPDATE writing_project_outlines SET deleted_at = NOW() WHERE project_id = ?";
                $delete_stmt = mysqli_prepare($dblink, $delete_sql);
                mysqli_stmt_bind_param($delete_stmt, "i", $project_id);
                mysqli_stmt_execute($delete_stmt);
            }
            
            // Insert new outline items
            $insert_sql = "INSERT INTO writing_project_outlines 
                          (project_id, outline_item_id, title, description, level, type, sort_order, is_auto_generated, content_selector) 
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                          ON DUPLICATE KEY UPDATE 
                          title = VALUES(title), description = VALUES(description), level = VALUES(level), 
                          type = VALUES(type), sort_order = VALUES(sort_order), is_auto_generated = VALUES(is_auto_generated),
                          content_selector = VALUES(content_selector), updated_at = NOW(), deleted_at = NULL";
            
            $insert_stmt = mysqli_prepare($dblink, $insert_sql);
            
            foreach ($outline as $index => $item) {
                $item_id = $item['id'] ?? 'item-' . time() . '-' . $index;
                $title = $item['title'] ?? '';
                $description = $item['description'] ?? null;
                $level = intval($item['level'] ?? 1);
                $type = $item['type'] ?? 'content';
                $sort_order = intval($item['sort_order'] ?? $index);
                $is_auto_generated = isset($item['is_auto_generated']) ? (bool) $item['is_auto_generated'] : false;
                $content_selector = $item['content_selector'] ?? null;
                
                mysqli_stmt_bind_param($insert_stmt, "isssisiss", 
                    $project_id, $item_id, $title, $description, $level, $type, 
                    $sort_order, $is_auto_generated, $content_selector);
                
                if (!mysqli_stmt_execute($insert_stmt)) {
                    throw new Exception("Failed to insert outline item: " . mysqli_error($dblink));
                }
            }
            
            // Update project timestamp
            $update_project_sql = "UPDATE writing_projects SET updated_at = NOW() WHERE id = ?";
            $update_project_stmt = mysqli_prepare($dblink, $update_project_sql);
            mysqli_stmt_bind_param($update_project_stmt, "i", $project_id);
            mysqli_stmt_execute($update_project_stmt);
            
            return ['success' => true, 'items_saved' => count($outline)];
        });
        
        echo json_encode([
            'success' => true,
            'message' => 'Outline saved successfully',
            'items_saved' => $result['items_saved']
        ]);
        
        flog(LEVEL_INFO, "Outline saved for project $project_id with " . count($outline) . " items", 'api');
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Save outline error: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save outline']);
    }
}

/**
 * Update single outline item
 */
function handleUpdateOutlineItem($user_id) {
    global $dblink;
    
    try {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!$input || !isset($input['project_id']) || !isset($input['item_id'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing required fields']);
            return;
        }
        
        $project_id = intval($input['project_id']);
        $item_id = $input['item_id'];
        
        // Verify project ownership
        if (!verifyProjectOwnership($project_id, $user_id)) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Use transaction for atomicity
        $result = executeInTransaction(function() use ($dblink, $project_id, $item_id, $input) {
            
            // Build update SQL dynamically based on provided fields
            $update_fields = [];
            $params = [];
            $types = "";
            
            if (isset($input['title'])) {
                $update_fields[] = "title = ?";
                $params[] = $input['title'];
                $types .= "s";
            }
            if (isset($input['description'])) {
                $update_fields[] = "description = ?";
                $params[] = $input['description'];
                $types .= "s";
            }
            if (isset($input['level'])) {
                $update_fields[] = "level = ?";
                $params[] = intval($input['level']);
                $types .= "i";
            }
            if (isset($input['type'])) {
                $update_fields[] = "type = ?";
                $params[] = $input['type'];
                $types .= "s";
            }
            if (isset($input['sort_order'])) {
                $update_fields[] = "sort_order = ?";
                $params[] = intval($input['sort_order']);
                $types .= "i";
            }
            if (isset($input['content_selector'])) {
                $update_fields[] = "content_selector = ?";
                $params[] = $input['content_selector'];
                $types .= "s";
            }
            
            if (empty($update_fields)) {
                throw new Exception("No fields to update");
            }
            
            $update_fields[] = "updated_at = NOW()";
            $sql = "UPDATE writing_project_outlines SET " . implode(', ', $update_fields) . 
                   " WHERE project_id = ? AND outline_item_id = ? AND deleted_at IS NULL";
            
            $params[] = $project_id;
            $params[] = $item_id;
            $types .= "is";
            
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, $types, ...$params);
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to update outline item: " . mysqli_error($dblink));
            }
            
            $affected_rows = mysqli_stmt_affected_rows($stmt);
            if ($affected_rows === 0) {
                throw new Exception("Outline item not found or no changes made");
            }
            
            return ['success' => true];
        });
        
        echo json_encode([
            'success' => true,
            'message' => 'Outline item updated successfully'
        ]);
        
        flog(LEVEL_INFO, "Outline item $item_id updated for project $project_id", 'api');
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Update outline item error: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update outline item']);
    }
}

/**
 * Delete outline item (soft delete)
 */
function handleDeleteOutlineItem($user_id) {
    global $dblink;
    
    try {
        $params = validateApiParameters(['project_id', 'item_id']);
        $project_id = intval($params['project_id']);
        $item_id = $params['item_id'];
        
        // Verify project ownership
        if (!verifyProjectOwnership($project_id, $user_id)) {
            http_response_code(403);
            echo json_encode(['error' => 'Access denied']);
            return;
        }
        
        // Use transaction for atomicity
        $result = executeInTransaction(function() use ($dblink, $project_id, $item_id) {
            
            $sql = "UPDATE writing_project_outlines SET deleted_at = NOW() 
                    WHERE project_id = ? AND outline_item_id = ? AND deleted_at IS NULL";
            
            $stmt = mysqli_prepare($dblink, $sql);
            mysqli_stmt_bind_param($stmt, "is", $project_id, $item_id);
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Failed to delete outline item: " . mysqli_error($dblink));
            }
            
            $affected_rows = mysqli_stmt_affected_rows($stmt);
            if ($affected_rows === 0) {
                throw new Exception("Outline item not found");
            }
            
            return ['success' => true];
        });
        
        echo json_encode([
            'success' => true,
            'message' => 'Outline item deleted successfully'
        ]);
        
        flog(LEVEL_INFO, "Outline item $item_id deleted for project $project_id", 'api');
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Delete outline item error: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to delete outline item']);
    }
}

/**
 * Verify project ownership
 */
function verifyProjectOwnership($project_id, $user_id) {
    global $dblink;
    
    $sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    return mysqli_num_rows($result) > 0;
}

// Handle the request
handleOutlineRequest();
?>