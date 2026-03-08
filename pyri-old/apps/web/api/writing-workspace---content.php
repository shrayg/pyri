<?php
/**
 * Writing Workspace Content Update API
 * Handles full content updates with version control
 * File size: ~300 lines (within modular limits)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Allow PUT and DELETE requests for this endpoint
if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'DELETE'])) {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once '../config/config.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once './shared/db.inc.php';
require_once './shared/writing-workspace-validation.inc.php';
require_once './shared/writing-workspace-db.inc.php';
require_once './shared/writing-workspace-content.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';

/**
 * Handle project delete request
 */
function handleProjectDeleteRequest() {
    global $dblink;
    
    try {
        // Validate authentication
        $user_id = JWTAuth::requireAuth();
        
        // Get and validate input
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            // For DELETE requests, also check URL parameters
            $project_id = $_GET['project_id'] ?? null;
            if (!$project_id) {
                http_response_code(400);
                echo json_encode(['error' => 'Missing project_id parameter']);
                return;
            }
            $input = ['project_id' => $project_id];
        }
        
        // Validate required parameters
        if (!isset($input['project_id'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing required parameter: project_id']);
            return;
        }
        
        $project_id = intval($input['project_id']);
        
        // Use transaction safety for delete operations
        $result = executeInTransaction(function($db) use ($project_id, $user_id) {
            // Verify project ownership
            $ownership_sql = "SELECT id, title FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
            $ownership_stmt = $db->prepare($ownership_sql);
            $ownership_stmt->execute([$project_id, $user_id]);
            $project_data = $ownership_stmt->fetch(PDO::FETCH_ASSOC);
            
            if (!$project_data) {
                throw new Exception('Project not found', 404);
            }
            
            // Soft delete the project (set deleted_at timestamp)
            $delete_sql = "UPDATE writing_projects SET deleted_at = NOW() WHERE id = ? AND user_id = ?";
            $delete_stmt = $db->prepare($delete_sql);
            
            if (!$delete_stmt->execute([$project_id, $user_id])) {
                throw new Exception('Failed to delete project');
            }
            
            $affected_rows = $delete_stmt->rowCount();
            
            if ($affected_rows === 0) {
                throw new Exception('Project not found or already deleted', 404);
            }
            
            // Soft delete related sections
            $sections_sql = "UPDATE writing_project_sections SET deleted_at = NOW() WHERE project_id = ?";
            $sections_stmt = $db->prepare($sections_sql);
            $sections_stmt->execute([$project_id]);
            
            // Soft delete related annotations
            $annotations_sql = "UPDATE writing_project_annotations SET deleted_at = NOW() WHERE project_id = ?";
            $annotations_stmt = $db->prepare($annotations_sql);
            $annotations_stmt->execute([$project_id]);
            
            return $project_data;
        });
        
        // Log successful deletion
        flog(LEVEL_INFO, "Project deleted: $project_id ('{$result['title']}') by user: $user_id", 'api');
        
        // Send success response
        echo json_encode([
            'success' => true,
            'message' => 'Project deleted successfully',
            'project_id' => $project_id,
            'project_title' => $result['title'],
            'deleted_at' => date('c')
        ]);
        
    } catch (Exception $e) {
        if ($e->getCode() === 404) {
            http_response_code(404);
            echo json_encode([
                'success' => false,
                'error' => 'Project not found',
                'message' => $e->getMessage()
            ]);
        } else {
            flog(LEVEL_ERROR, "Error deleting project: " . $e->getMessage(), 'api-error');
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Project deletion failed',
                'message' => 'An internal error occurred'
            ]);
        }
    }
}

/**
 * Handle content update request
 */
function handleContentUpdateRequest() {
    global $dblink;
    
    try {
        // Validate authentication
        $user_id = JWTAuth::requireAuth();
        
        // Get and validate input
        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON input']);
            return;
        }
        
        // Validate required parameters
        $required_params = ['project_id', 'content'];
        foreach ($required_params as $param) {
            if (!isset($input[$param])) {
                http_response_code(400);
                echo json_encode(['error' => "Missing required parameter: $param"]);
                return;
            }
        }
        
        $project_id = intval($input['project_id']);
        $content = $input['content'];
        $version_comment = $input['version_comment'] ?? '';
        $force_update = $input['force_update'] ?? false;
        
        // Verify project ownership
        $ownership_sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
        $ownership_stmt = mysqli_prepare($dblink, $ownership_sql);
        mysqli_stmt_bind_param($ownership_stmt, "ii", $project_id, $user_id);
        mysqli_stmt_execute($ownership_stmt);
        $ownership_result = mysqli_stmt_get_result($ownership_stmt);
        
        if (!mysqli_fetch_assoc($ownership_result)) {
            mysqli_stmt_close($ownership_stmt);
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            return;
        }
        mysqli_stmt_close($ownership_stmt);
        
        // Load current project to check version
        $current_project = loadWritingProject($project_id, $user_id);
        if (!$current_project) {
            http_response_code(404);
            echo json_encode(['error' => 'Project not found']);
            return;
        }
        
        // Check for conflicts unless force update
        if (!$force_update && isset($input['last_modified'])) {
            $has_conflicts = checkContentConflicts($project_id, $input['last_modified']);
            if ($has_conflicts) {
                echo json_encode([
                    'success' => false,
                    'conflict' => true,
                    'message' => 'Content has been modified. Use force_update to override.',
                    'current_content' => $current_project['content'],
                    'current_modified' => $current_project['last_modified']
                ]);
                return;
            }
        }
        
        // Begin transaction for content update operations
        mysqli_begin_transaction($dblink);
        
        try {
            // Create version backup before updating
            $backup_created = createVersionBackup($project_id, $current_project, $version_comment);
            
            // Process content update
            $processed_content = processContentUpdate($content);
            
            // Generate document outline and extract citations
            $outline = generateDocumentOutline($content);
            $citations = extractCitations($content);
            $keywords = extractKeywords($content);
            
            // Prepare comprehensive update data
            $update_data = [
                'content' => $processed_content['content'],
                'content_plain' => $processed_content['content_plain'],
                'word_count' => $processed_content['word_count'],
                'metadata' => json_encode([
                    'outline' => $outline,
                    'citations' => $citations,
                    'keywords' => $keywords,
                    'last_full_update' => date('c'),
                    'version_comment' => $version_comment,
                    'complexity_analysis' => analyzeContentComplexity($content)
                ])
            ];
            
            // Save to database
            $save_result = saveWritingProject($project_id, $update_data, $user_id);
            
            if (!$save_result) {
                throw new Exception('Failed to update content');
            }
            
            // Update project sections if outline changed
            updateProjectSections($project_id, $outline);
            
            // Commit transaction if all operations succeeded
            mysqli_commit($dblink);
            
        } catch (Exception $e) {
            // Rollback transaction on any error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Content update transaction failed for project: $project_id - " . $e->getMessage(), 'api');
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Failed to update content'
            ]);
            return;
        }
        
        // Calculate comprehensive content statistics
        $content_stats = calculateComprehensiveStats($content);
        
        // Log successful update
        flog(LEVEL_INFO, "Content updated for project: $project_id (words: {$processed_content['word_count']})", 'api');
        
        // Send success response
        echo json_encode([
            'success' => true,
            'updated_at' => date('c'),
            'content_stats' => $content_stats,
            'outline' => $outline,
            'citations' => $citations,
            'backup_created' => $backup_created,
            'meta' => [
                'word_count' => $processed_content['word_count'],
                'character_count' => $processed_content['character_count'],
                'sections_updated' => count($outline),
                'citations_found' => count($citations),
                'version_backup' => $backup_created
            ]
        ]);
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error in content update: " . $e->getMessage(), 'api-error');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Content update failed',
            'message' => 'An internal error occurred'
        ]);
    }
}

/**
 * Create version backup before major content update
 * 
 * @param int $project_id Project ID
 * @param array $current_project Current project data
 * @param string $version_comment Optional version comment
 * @return bool Success status
 */
function createVersionBackup($project_id, $current_project, $version_comment = '') {
    global $dblink;
    
    $sql = "INSERT INTO writing_project_backups 
            (project_id, user_id, content, content_plain, word_count, backup_type, version_comment, created_at) 
            VALUES (?, ?, ?, ?, ?, 'version', ?, NOW())";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_WARNING, 'Failed to create version backup: ' . mysqli_error($dblink), 'sql');
        return false;
    }
    
    mysqli_stmt_bind_param($stmt, "iissis", 
        $project_id, 
        $current_project['user_id'], 
        $current_project['content'], 
        $current_project['content_plain'], 
        $current_project['word_count'],
        $version_comment
    );
    
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    if ($success) {
        flog(LEVEL_DEBUG, "Version backup created for project: $project_id", 'api');
    }
    
    return $success;
}

/**
 * Update project sections based on new outline
 * 
 * @param int $project_id Project ID
 * @param array $outline Document outline
 * @return bool Success status
 */
function updateProjectSections($project_id, $outline) {
    global $dblink;
    
    try {
        mysqli_begin_transaction($dblink);
        
        // Get existing sections
        $existing_sections = loadProjectSections($project_id);
        $existing_titles = array_column($existing_sections, 'section_title');
        
        // Process new outline
        foreach ($outline as $index => $section) {
            $title = $section['title'];
            $type = $section['type'];
            $order = $index + 1;
            
            // Check if section already exists
            if (in_array($title, $existing_titles)) {
                // Update existing section order
                $sql = "UPDATE writing_project_sections 
                       SET section_order = ?, section_type = ?, updated_at = NOW() 
                       WHERE project_id = ? AND section_title = ? AND deleted_at IS NULL";
                $stmt = mysqli_prepare($dblink, $sql);
                mysqli_stmt_bind_param($stmt, "isis", $order, $type, $project_id, $title);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                // Create new section
                $sql = "INSERT INTO writing_project_sections 
                       (project_id, section_title, section_type, section_order, created_at, updated_at) 
                       VALUES (?, ?, ?, ?, NOW(), NOW())";
                $stmt = mysqli_prepare($dblink, $sql);
                mysqli_stmt_bind_param($stmt, "issi", $project_id, $title, $type, $order);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
        
        mysqli_commit($dblink);
        return true;
        
    } catch (Exception $e) {
        mysqli_rollback($dblink);
        flog(LEVEL_ERROR, "Failed to update project sections: " . $e->getMessage(), 'api-error');
        return false;
    }
}

/**
 * Calculate comprehensive content statistics
 * 
 * @param string $content HTML content
 * @return array Comprehensive statistics
 */
function calculateComprehensiveStats($content) {
    $plain_text = strip_tags($content);
    $reading_time = calculateReadingTime($content);
    $complexity = analyzeContentComplexity($content);
    $outline = generateDocumentOutline($content);
    $citations = extractCitations($content);
    $keywords = extractKeywords($content, 10);
    
    return [
        'word_count' => str_word_count($plain_text),
        'character_count' => strlen($plain_text),
        'character_count_with_spaces' => strlen($content),
        'paragraph_count' => substr_count($content, '<p>'),
        'heading_count' => count($outline),
        'citation_count' => count($citations),
        'reading_time' => $reading_time,
        'complexity' => $complexity,
        'top_keywords' => array_slice($keywords, 0, 5, true),
        'last_updated' => date('c')
    ];
}

/**
 * Get content difference between versions
 * 
 * @param string $old_content Old content
 * @param string $new_content New content
 * @return array Difference analysis
 */
function getContentDifference($old_content, $new_content) {
    $old_words = str_word_count(strip_tags($old_content));
    $new_words = str_word_count(strip_tags($new_content));
    
    $word_diff = $new_words - $old_words;
    $percentage_change = $old_words > 0 ? (($word_diff / $old_words) * 100) : 100;
    
    return [
        'words_added' => max(0, $word_diff),
        'words_removed' => max(0, -$word_diff),
        'net_change' => $word_diff,
        'percentage_change' => round($percentage_change, 2),
        'change_type' => $word_diff > 0 ? 'expansion' : ($word_diff < 0 ? 'reduction' : 'revision')
    ];
}

/**
 * Validate content update input
 * 
 * @param array $input Input data
 * @return array Validation result
 */
function validateContentUpdateInput($input) {
    $errors = [];
    
    // Project ID validation
    if (!isset($input['project_id']) || !is_numeric($input['project_id'])) {
        $errors[] = 'Invalid project ID';
    }
    
    // Content validation
    if (!isset($input['content'])) {
        $errors[] = 'Content is required';
    } elseif (strlen($input['content']) > 10485760) { // 10MB limit
        $errors[] = 'Content exceeds maximum size (10MB)';
    }
    
    // Version comment validation
    if (isset($input['version_comment']) && strlen($input['version_comment']) > 500) {
        $errors[] = 'Version comment must be less than 500 characters';
    }
    
    return [
        'valid' => empty($errors),
        'errors' => $errors
    ];
}

/**
 * Get content history for project
 * 
 * @param int $project_id Project ID
 * @param int $limit Number of versions to return
 * @return array Content history
 */
function getContentHistory($project_id, $limit = 10) {
    global $dblink;
    
    $sql = "SELECT id, word_count, backup_type, version_comment, created_at 
            FROM writing_project_backups 
            WHERE project_id = ? 
            ORDER BY created_at DESC 
            LIMIT ?";
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $limit);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $history = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    return $history;
}

// Handle the request based on HTTP method
try {
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'PUT':
            handleContentUpdateRequest();
            break;
        case 'DELETE':
            handleProjectDeleteRequest();
            break;
        default:
            http_response_code(405);
            echo json_encode(['error' => 'Method not allowed']);
            break;
    }
} catch (Exception $e) {
    flog(LEVEL_FATAL, "Unhandled exception in writing-workspace---content.php: " . $e->getMessage(), 'api-error');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Internal server error']);
}
?>