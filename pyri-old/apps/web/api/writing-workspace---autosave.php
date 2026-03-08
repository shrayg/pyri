<?php
/**
 * Writing Workspace Auto-Save API
 * Handles background content saving with conflict detection
 * File size: ~300 lines (within modular limits)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

// Only allow POST requests for this endpoint
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once '../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once './shared/writing-workspace-validation.inc.php';
require_once './shared/writing-workspace-db.inc.php';
require_once './shared/writing-workspace-content.inc.php';
require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';

// Initialize background job queue for writing project embeddings
$jobQueue = new BackgroundJobQueue();

/**
 * Handle auto-save request
 */
function handleAutoSaveRequest() {
    global $dblink;

    try {
        // Get PDO connection for modern queries
        $pdo = getDbConnection();
        // Debug logging
        flog(LEVEL_DEBUG, "Auto-save request received", 'api');
        
        // Validate authentication
        $user_id = JWTAuth::requireAuth();
        flog(LEVEL_DEBUG, "Auto-save user authenticated: $user_id", 'api');
        
        // Get and validate input
        $raw_input = file_get_contents('php://input');
        flog(LEVEL_DEBUG, "Auto-save raw input: " . substr($raw_input, 0, 200), 'api');
        
        $input = json_decode($raw_input, true);
        if (!$input) {
            flog(LEVEL_ERROR, "Auto-save invalid JSON: " . json_last_error_msg(), 'api');
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON input']);
            return;
        }
        
        flog(LEVEL_DEBUG, "Auto-save parsed input: " . json_encode($input), 'api');
        
        // Validate required parameters
        if (!isset($input['content'])) {
            flog(LEVEL_ERROR, "Auto-save missing content parameter", 'api');
            http_response_code(400);
            echo json_encode(['error' => 'content is required']);
            return;
        }
        
        $project_id = isset($input['project_id']) ? intval($input['project_id']) : null;
        $content = $input['content'];
        $title = $input['title'] ?? 'Untitled Document';
        $last_modified_client = $input['last_modified'] ?? null;
        
        // If no project_id provided, create a new project
        if (!$project_id) {
            $project_id = createNewWritingProject($user_id, $title, $content);
            if (!$project_id) {
                flog(LEVEL_ERROR, "Failed to create new project for user: $user_id", 'api');
                http_response_code(500);
                echo json_encode(['error' => 'Failed to create new project']);
                return;
            }
            
            flog(LEVEL_INFO, "Auto-save created new project: $project_id for user: $user_id", 'api');

            // Queue job to save new writing project to chat microservice
            try {
                global $jobQueue;
                $jobQueue->queueSaveWritingProjectJob($user_id, $project_id);
            } catch (Exception $e) {
                flog(LEVEL_ERROR, "Failed to queue save_writing_project job for new project: " . $e->getMessage(), 'api-error');
            }

            // Return success with new project ID
            echo json_encode([
                'success' => true,
                'project_created' => true,
                'project_id' => $project_id,
                'saved_at' => date('c'),
                'content_stats' => calculateContentStats($content),
                'meta' => [
                    'word_count' => str_word_count(strip_tags($content)),
                    'character_count' => strlen(strip_tags($content)),
                    'auto_save' => true,
                    'new_project' => true
                ]
            ]);
            return;
        }
        
        flog(LEVEL_DEBUG, "Auto-save processing - project: $project_id, user: $user_id", 'api');
        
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
        flog(LEVEL_DEBUG, "Auto-save project ownership verified", 'api');
        
        // Check for conflicts if client provides last_modified timestamp
        $has_conflicts = false;
        if ($last_modified_client) {
            $has_conflicts = checkContentConflicts($project_id, $last_modified_client);
        }
        
        if ($has_conflicts) {
            flog(LEVEL_WARNING, "Auto-save conflict detected for project: $project_id", 'api');
            echo json_encode([
                'success' => false,
                'conflict' => true,
                'message' => 'Content has been modified by another session',
                'timestamp' => date('c')
            ]);
            return;
        }
        
        // Get current content hash BEFORE updating for throttling check
        $prevStateStmt = $pdo->prepare("
            SELECT MD5(content) as content_hash, updated_at
            FROM writing_projects
            WHERE id = ? AND user_id = ?
        ");
        $prevStateStmt->execute([$project_id, $user_id]);
        $prevState = $prevStateStmt->fetch();

        // Process content for saving
        $processed_content = processContentUpdate($content);

        // Prepare data for saving
        $save_data = [
            'content' => $processed_content['content'],
            'content_plain' => $processed_content['content_plain'],
            'word_count' => $processed_content['word_count']
        ];

        // Include title if provided
        if ($title !== 'Untitled Document') {
            $save_data['title'] = $title;
        }

        // Save to database
        $save_result = saveWritingProject($project_id, $save_data, $user_id);

        if (!$save_result) {
            flog(LEVEL_ERROR, "Auto-save failed for project: $project_id", 'api');
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Failed to save content'
            ]);
            return;
        }

        // Generate updated stats
        $content_stats = calculateContentStats($content);

        // Log successful auto-save
        flog(LEVEL_DEBUG, "Auto-save successful for project: $project_id (words: {$processed_content['word_count']})", 'api');

        // Queue job to save writing project to chat microservice for embeddings
        // Only queue if content has actually changed (based on MD5 hash)
        try {
            global $jobQueue;

            // Check if we should queue based on content change
            $shouldQueue = false;

            if ($prevState) {
                $currentHash = md5($content);
                $contentChanged = ($currentHash !== $prevState['content_hash']);

                // Only queue if content has actually changed
                if ($contentChanged) {
                    $shouldQueue = true;
                    flog(LEVEL_DEBUG, "Queuing embedding job: content changed", 'queue');
                } else {
                    flog(LEVEL_DEBUG, "Skipping embedding queue: no content change", 'queue');
                }
            } else {
                // First save, always queue
                $shouldQueue = true;
                flog(LEVEL_DEBUG, "Queuing embedding job: first save", 'queue');
            }

            if ($shouldQueue) {
                $jobQueue->queueSaveWritingProjectJob($user_id, $project_id);
            }
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue save_writing_project job: " . $e->getMessage(), 'api-error');
            // Don't fail the autosave if queuing fails
        }

        // Send success response
        echo json_encode([
            'success' => true,
            'saved_at' => date('c'),
            'content_stats' => $content_stats,
            'conflicts' => false,
            'meta' => [
                'word_count' => $processed_content['word_count'],
                'character_count' => $processed_content['character_count'],
                'auto_save' => true
            ]
        ]);
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error in auto-save: " . $e->getMessage() . " - Stack: " . $e->getTraceAsString(), 'api-error');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Auto-save failed: ' . $e->getMessage(),
            'message' => 'An internal error occurred'
        ]);
    }
}

/**
 * Calculate content statistics for auto-save response
 * 
 * @param string $content HTML content
 * @return array Content statistics
 */
function calculateContentStats($content) {
    $plain_text = strip_tags($content);
    $reading_time = calculateReadingTime($content);
    
    return [
        'word_count' => str_word_count($plain_text),
        'character_count' => strlen($plain_text),
        'character_count_with_spaces' => strlen($content),
        'paragraph_count' => substr_count($content, '<p>'),
        'reading_time' => $reading_time,
        'last_updated' => date('c')
    ];
}

/**
 * Validate auto-save specific input
 * 
 * @param array $input Input data
 * @return bool True if valid
 */
function validateAutoSaveInput($input) {
    // Project ID validation
    if (!isset($input['project_id']) || !is_numeric($input['project_id'])) {
        return false;
    }
    
    // Content validation (can be empty for new projects)
    if (!isset($input['content'])) {
        return false;
    }
    
    // Content size validation (10MB limit)
    if (strlen($input['content']) > 10485760) {
        return false;
    }
    
    return true;
}

/**
 * Handle auto-save queue for multiple rapid saves
 * Note: JWT is stateless, so queuing is simplified to immediate saves
 * 
 * @param int $project_id Project ID
 * @param string $content Content to save
 * @param int $user_id User ID
 * @return array Queue status
 */
function handleAutoSaveQueue($project_id, $content, $user_id) {
    // JWT is stateless, so we save immediately
    // Rate limiting can be implemented via database or cache if needed
    return ['queued' => false];
}

/**
 * Process queued auto-saves
 * Note: JWT is stateless, so no queuing mechanism available
 * 
 * @param int $project_id Project ID
 * @return bool Success status
 */
function processQueuedAutoSaves($project_id) {
    // JWT is stateless, no queuing mechanism
    return true;
}

/**
 * Get auto-save status for a project
 * Note: JWT is stateless, so status is simplified
 * 
 * @param int $project_id Project ID
 * @param int $user_id User ID
 * @return array Auto-save status
 */
function getAutoSaveStatus($project_id, $user_id) {
    // JWT is stateless, return basic status
    return [
        'has_queued_save' => false,
        'last_save_time' => null,
        'queue_size' => 0
    ];
}

/**
 * Create a new writing project
 * 
 * @param int $user_id User ID
 * @param string $title Project title
 * @param string $content Initial content
 * @return int|false Project ID or false on failure
 */
function createNewWritingProject($user_id, $title, $content) {
    global $dblink;
    
    try {
        // Process content for saving
        $processed_content = processContentUpdate($content);
        
        $sql = "INSERT INTO writing_projects 
                (user_id, title, description, content, content_plain, word_count, 
                 category, status, created_at, updated_at, last_modified) 
                VALUES (?, ?, '', ?, ?, ?, 'article', 'draft', NOW(), NOW(), NOW())";
        
        $stmt = mysqli_prepare($dblink, $sql);
        if (!$stmt) {
            flog(LEVEL_ERROR, 'Database prepare failed in createNewWritingProject: ' . mysqli_error($dblink), 'sql');
            return false;
        }
        
        mysqli_stmt_bind_param($stmt, "isssi", 
            $user_id, 
            $title, 
            $processed_content['content'], 
            $processed_content['content_plain'], 
            $processed_content['word_count']
        );
        
        $success = mysqli_stmt_execute($stmt);
        
        if ($success) {
            $project_id = mysqli_insert_id($dblink);
            mysqli_stmt_close($stmt);
            
            flog(LEVEL_INFO, "New writing project created: $project_id for user: $user_id", 'api');
            return $project_id;
        } else {
            flog(LEVEL_ERROR, 'Failed to create new writing project: ' . mysqli_stmt_error($stmt), 'sql');
            mysqli_stmt_close($stmt);
            return false;
        }
        
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error creating new writing project: " . $e->getMessage(), 'api-error');
        return false;
    }
}

/**
 * Create auto-save backup
 * 
 * @param int $project_id Project ID
 * @param string $content Content to backup
 * @param int $user_id User ID
 * @return bool Success status
 */
function createAutoSaveBackup($project_id, $content, $user_id) {
    global $dblink;
    
    // Create backup table entry (simplified version)
    $sql = "INSERT INTO writing_project_backups (project_id, user_id, content, backup_type, created_at) 
            VALUES (?, ?, ?, 'autosave', NOW())";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in createAutoSaveBackup: ' . mysqli_error($dblink), 'sql');
        return false;
    }
    
    mysqli_stmt_bind_param($stmt, "iis", $project_id, $user_id, $content);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    if ($success) {
        // Clean up old backups (keep only last 10 auto-saves)
        $cleanup_sql = "DELETE FROM writing_project_backups 
                       WHERE project_id = ? AND backup_type = 'autosave' 
                       AND id NOT IN (
                           SELECT id FROM (
                               SELECT id FROM writing_project_backups 
                               WHERE project_id = ? AND backup_type = 'autosave'
                               ORDER BY created_at DESC LIMIT 10
                           ) AS recent_backups
                       )";
        
        $cleanup_stmt = mysqli_prepare($dblink, $cleanup_sql);
        mysqli_stmt_bind_param($cleanup_stmt, "ii", $project_id, $project_id);
        mysqli_stmt_execute($cleanup_stmt);
        mysqli_stmt_close($cleanup_stmt);
    }
    
    return $success;
}

// Handle the request
try {
    handleAutoSaveRequest();
} catch (Exception $e) {
    flog(LEVEL_FATAL, "Unhandled exception in writing-workspace---autosave.php: " . $e->getMessage(), 'api-error');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Internal server error']);
}
?>