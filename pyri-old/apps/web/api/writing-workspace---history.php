<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

require_once '../config/config.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once './shared/db.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';

try {
    // Validate authentication
    $user_id = JWTAuth::requireAuth();
    
    // Route based on HTTP method
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            handleGetVersionHistory($user_id);
            break;
        case 'POST':
            handleCreateVersion($user_id);
            break;
        case 'PUT':
            handleRestoreVersion($user_id);
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Error in writing-workspace---history.php: " . $e->getMessage(), 'api-error');
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}

/**
 * Handle GET request - list version history or get specific version
 */
function handleGetVersionHistory($user_id) {
    global $dblink;
    
    $project_id = $_GET['project_id'] ?? null;
    $version_id = $_GET['version_id'] ?? null;
    
    if (!$project_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Project ID required']);
        return;
    }
    
    $project_id = intval($project_id);
    
    // Verify project ownership
    $ownership_sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    $ownership_stmt = mysqli_prepare($dblink, $ownership_sql);
    mysqli_stmt_bind_param($ownership_stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($ownership_stmt);
    $ownership_result = mysqli_stmt_get_result($ownership_stmt);
    
    if (!mysqli_fetch_assoc($ownership_result)) {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
        mysqli_stmt_close($ownership_stmt);
        return;
    }
    mysqli_stmt_close($ownership_stmt);
    
    if ($version_id) {
        // Get specific version
        handleGetSpecificVersion($project_id, intval($version_id));
    } else {
        // List all versions
        handleListVersions($project_id);
    }
}

/**
 * List all versions for a project
 */
function handleListVersions($project_id) {
    global $dblink;
    
    $limit = min(50, max(1, intval($_GET['limit'] ?? 20)));
    $offset = max(0, intval($_GET['offset'] ?? 0));
    
    $sql = "SELECT 
                id, version_number, title, word_count, character_count,
                version_type, trigger_reason, version_comment, 
                created_at, metadata
            FROM writing_project_versions 
            WHERE project_id = ? 
            ORDER BY created_at DESC, version_number DESC 
            LIMIT ? OFFSET ?";
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "iii", $project_id, $limit, $offset);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $versions = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    // Get total count
    $count_sql = "SELECT COUNT(*) as total FROM writing_project_versions WHERE project_id = ?";
    $count_stmt = mysqli_prepare($dblink, $count_sql);
    mysqli_stmt_bind_param($count_stmt, "i", $project_id);
    mysqli_stmt_execute($count_stmt);
    $count_result = mysqli_stmt_get_result($count_stmt);
    $total_count = mysqli_fetch_assoc($count_result)['total'];
    mysqli_stmt_close($count_stmt);
    
    // Process metadata and timestamps for each version
    foreach ($versions as &$version) {
        if ($version['metadata']) {
            $version['metadata'] = json_decode($version['metadata'], true);
        }
        
        // Convert timestamps to ISO 8601 format with timezone
        // Note: Database times are stored in UTC, but PHP timezone is set to Europe/Prague
        if ($version['created_at']) {
            $version['created_at'] = date('c', strtotime($version['created_at'] . ' UTC'));
        }
        if (isset($version['updated_at']) && $version['updated_at']) {
            $version['updated_at'] = date('c', strtotime($version['updated_at'] . ' UTC'));
        }
    }
    
    echo json_encode([
        'success' => true,
        'data' => $versions,
        'pagination' => [
            'total' => $total_count,
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + $limit) < $total_count
        ]
    ]);
}

/**
 * Get specific version with full content
 */
function handleGetSpecificVersion($project_id, $version_id) {
    global $dblink;
    
    $sql = "SELECT * FROM writing_project_versions WHERE project_id = ? AND id = ?";
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $version_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $version = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$version) {
        http_response_code(404);
        echo json_encode(['error' => 'Version not found']);
        return;
    }
    
    // Process metadata and timestamps
    if ($version['metadata']) {
        $version['metadata'] = json_decode($version['metadata'], true);
    }
    
    // Convert timestamps to ISO 8601 format with timezone
    // Note: Database times are stored in UTC, but PHP timezone is set to Europe/Prague
    if ($version['created_at']) {
        $version['created_at'] = date('c', strtotime($version['created_at'] . ' UTC'));
    }
    if (isset($version['updated_at']) && $version['updated_at']) {
        $version['updated_at'] = date('c', strtotime($version['updated_at'] . ' UTC'));
    }
    
    echo json_encode([
        'success' => true,
        'data' => $version
    ]);
}

/**
 * Handle POST request - create manual version
 */
function handleCreateVersion($user_id) {
    global $dblink;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['project_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required parameter: project_id']);
        return;
    }
    
    $project_id = intval($input['project_id']);
    $version_comment = $input['version_comment'] ?? 'Manual save';
    
    // Verify project ownership and get current data
    $project_sql = "SELECT * FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    $project_stmt = mysqli_prepare($dblink, $project_sql);
    mysqli_stmt_bind_param($project_stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($project_stmt);
    $project_result = mysqli_stmt_get_result($project_stmt);
    $project = mysqli_fetch_assoc($project_result);
    mysqli_stmt_close($project_stmt);
    
    if (!$project) {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
        return;
    }
    
    try {
        $version_id = executeInTransaction(function($db) use ($project, $version_comment, $user_id) {
            return createProjectVersion($db, $project, 'manual', 'user_requested', $version_comment);
        });
        
        echo json_encode([
            'success' => true,
            'version_id' => $version_id,
            'message' => 'Version created successfully'
        ]);
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error creating manual version: " . $e->getMessage(), 'api-error');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create version']);
    }
}

/**
 * Handle PUT request - restore version
 */
function handleRestoreVersion($user_id) {
    global $dblink;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['project_id']) || !isset($input['version_id'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing required parameters: project_id, version_id']);
        return;
    }
    
    $project_id = intval($input['project_id']);
    $version_id = intval($input['version_id']);
    $create_backup = $input['create_backup'] ?? true;
    
    try {
        $result = executeInTransaction(function($db) use ($project_id, $version_id, $user_id, $create_backup) {
            // Verify project ownership
            $project_sql = "SELECT * FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
            $project_stmt = $db->prepare($project_sql);
            $project_stmt->execute([$project_id, $user_id]);
            $current_project = $project_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$current_project) {
                throw new Exception('Project not found', 404);
            }
            
            // Get the version to restore
            $version_sql = "SELECT * FROM writing_project_versions WHERE project_id = ? AND id = ?";
            $version_stmt = $db->prepare($version_sql);
            $version_stmt->execute([$project_id, $version_id]);
            $version = $version_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$version) {
                throw new Exception('Version not found', 404);
            }
            
            // Create backup of current state if requested
            if ($create_backup) {
                createProjectVersion($db, $current_project, 'pre_operation', 'restore_backup', 
                    "Backup before restoring to version {$version['version_number']}");
            }
            
            // Update current project with version content
            $update_sql = "UPDATE writing_projects 
                          SET title = ?, content = ?, content_plain = ?, word_count = ?, 
                              last_modified = NOW(), updated_at = NOW()
                          WHERE id = ? AND user_id = ?";
            $update_stmt = $db->prepare($update_sql);
            $update_result = $update_stmt->execute([
                $version['title'],
                $version['content'],
                $version['content_plain'],
                $version['word_count'],
                $project_id,
                $user_id
            ]);
            
            if (!$update_result) {
                throw new Exception('Failed to restore version');
            }
            
            return [
                'version_number' => $version['version_number'],
                'version_title' => $version['title'],
                'restored_word_count' => $version['word_count']
            ];
        });
        
        echo json_encode([
            'success' => true,
            'message' => 'Version restored successfully',
            'restored_version' => $result['version_number'],
            'title' => $result['version_title'],
            'word_count' => $result['restored_word_count']
        ]);
        
    } catch (Exception $e) {
        $code = $e->getCode() === 404 ? 404 : 500;
        http_response_code($code);
        echo json_encode([
            'error' => $e->getMessage(),
            'success' => false
        ]);
    }
}

/**
 * Create a new project version
 */
function createProjectVersion($db, $project, $version_type = 'auto', $trigger_reason = '', $version_comment = '') {
    // Get next version number
    $version_sql = "SELECT COALESCE(MAX(version_number), 0) + 1 as next_version FROM writing_project_versions WHERE project_id = ?";
    $version_stmt = $db->prepare($version_sql);
    $version_stmt->execute([$project['id']]);
    $next_version = $version_stmt->fetch(PDO::FETCH_ASSOC)['next_version'];
    
    // Calculate character count
    $character_count = strlen(strip_tags($project['content'] ?? ''));
    
    // Create metadata
    $metadata = [
        'original_project_word_count' => $project['word_count'],
        'original_project_status' => $project['status'],
        'created_by_trigger' => $trigger_reason
    ];
    
    // Insert version
    $insert_sql = "INSERT INTO writing_project_versions 
                   (project_id, user_id, version_number, title, content, content_plain, 
                    word_count, character_count, version_type, trigger_reason, version_comment, metadata)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $insert_stmt = $db->prepare($insert_sql);
    $insert_result = $insert_stmt->execute([
        $project['id'],
        $project['user_id'],
        $next_version,
        $project['title'],
        $project['content'],
        $project['content_plain'],
        $project['word_count'] ?? 0,
        $character_count,
        $version_type,
        $trigger_reason,
        $version_comment,
        json_encode($metadata)
    ]);
    
    if (!$insert_result) {
        throw new Exception('Failed to create version');
    }
    
    $version_id = $db->lastInsertId();
    
    flog(LEVEL_INFO, "Version created: project_id={$project['id']}, version_id={$version_id}, version_number={$next_version}, type={$version_type}", 'api');
    
    return $version_id;
}

?>