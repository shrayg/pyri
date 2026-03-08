<?php
/**
 * Writing Workspace Database Utilities
 * File size: ~400 lines (within modular limits)
 */

// Handle different execution contexts (direct API call vs test)
if (file_exists('./shared/db.inc.php')) {
    require_once './shared/db.inc.php';
} else {
    require_once __DIR__ . '/db.inc.php';
}

/**
 * Load a complete writing project with all related data
 * 
 * @param int $project_id Project ID
 * @param int $user_id User ID for ownership verification
 * @return array|null Project data with sections and metadata
 */
function loadWritingProject($project_id, $user_id) {
    global $dblink;
    
    // Load main project data
    $sql = "SELECT wp.*, wc.category_name
            FROM writing_projects wp
            LEFT JOIN writing_categories wc ON wp.category = wc.category_name
            WHERE wp.id = ? AND wp.user_id = ? AND wp.deleted_at IS NULL";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in loadWritingProject: ' . mysqli_error($dblink), 'sql');
        throw new Exception('Database error');
    }
    
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $project = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$project) {
        return null;
    }
    
    // Load project sections
    $project['sections'] = loadProjectSections($project_id);
    
    // Load project annotations
    $project['annotations'] = loadProjectAnnotations($project_id);
    
    // Load project metadata
    if (!empty($project['metadata'])) {
        $project['metadata'] = json_decode($project['metadata'], true);
    }
    
    if (!empty($project['ai_assistant_settings'])) {
        $project['ai_assistant_settings'] = json_decode($project['ai_assistant_settings'], true);
    }
    
    flog(LEVEL_DEBUG, "Loaded project $project_id for user $user_id", 'sql');
    return $project;
}

/**
 * Load sections for a writing project
 * 
 * @param int $project_id Project ID
 * @return array Array of sections ordered by section_order
 */
function loadProjectSections($project_id) {
    global $dblink;
    
    $sql = "SELECT * FROM writing_project_sections 
            WHERE project_id = ? AND deleted_at IS NULL 
            ORDER BY section_order ASC, created_at ASC";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in loadProjectSections: ' . mysqli_error($dblink), 'sql');
        return [];
    }
    
    mysqli_stmt_bind_param($stmt, "i", $project_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $sections = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    return $sections;
}

/**
 * Load annotations for a writing project
 * 
 * @param int $project_id Project ID
 * @return array Array of annotations
 */
function loadProjectAnnotations($project_id) {
    global $dblink;
    
    $sql = "SELECT wpa.*, wps.section_title
            FROM writing_project_annotations wpa
            LEFT JOIN writing_project_sections wps ON wpa.section_id = wps.id
            WHERE wpa.project_id = ? AND wpa.deleted_at IS NULL
            ORDER BY wpa.created_at DESC";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in loadProjectAnnotations: ' . mysqli_error($dblink), 'sql');
        return [];
    }
    
    mysqli_stmt_bind_param($stmt, "i", $project_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $annotations = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    return $annotations;
}

/**
 * Save writing project with version tracking
 * 
 * @param int $project_id Project ID
 * @param array $data Project data to save
 * @param int $user_id User ID
 * @return bool Success status
 */
function saveWritingProject($project_id, $data, $user_id) {
    global $dblink;
    
    $update_fields = [];
    $params = [];
    $param_types = '';
    
    // Build dynamic update query
    foreach ($data as $field => $value) {
        if (in_array($field, ['title', 'description', 'content', 'content_plain', 'status', 'word_count', 'metadata'])) {
            $update_fields[] = "$field = ?";
            $params[] = $value;
            $param_types .= is_int($value) ? 'i' : 's';
        }
    }
    
    if (empty($update_fields)) {
        return false;
    }
    
    $update_fields[] = 'last_modified = NOW()';
    $update_fields[] = 'updated_at = NOW()';
    
    $params[] = $project_id;
    $params[] = $user_id;
    $param_types .= 'ii';
    
    $sql = "UPDATE writing_projects SET " . implode(', ', $update_fields) . 
           " WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in saveWritingProject: ' . mysqli_error($dblink), 'sql');
        throw new Exception('Database error');
    }
    
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    $success = mysqli_stmt_execute($stmt);
    $affected_rows = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    
    if ($success && $affected_rows > 0) {
        flog(LEVEL_DEBUG, "Project $project_id saved successfully for user $user_id", 'sql');
        return true;
    }
    
    return false;
}

/**
 * Create a new writing project
 * 
 * @param array $data Project data
 * @param int $user_id User ID
 * @return int|false New project ID or false on failure
 */
function createWritingProject($data, $user_id) {
    global $dblink;
    
    $sql = "INSERT INTO writing_projects (user_id, title, description, content, content_plain, 
            category, status, word_count, metadata, ai_assistant_settings, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in createWritingProject: ' . mysqli_error($dblink), 'sql');
        throw new Exception('Database error');
    }
    
    $title = $data['title'] ?? '';
    $description = $data['description'] ?? '';
    $content = $data['content'] ?? '';
    $content_plain = $data['content_plain'] ?? '';
    $category = $data['category'] ?? 'article';
    $status = $data['status'] ?? 'draft';
    $word_count = $data['word_count'] ?? 0;
    $metadata = isset($data['metadata']) ? json_encode($data['metadata']) : null;
    $ai_settings = isset($data['ai_assistant_settings']) ? json_encode($data['ai_assistant_settings']) : null;
    
    mysqli_stmt_bind_param($stmt, "isssssiiSS", 
        $user_id, $title, $description, $content, $content_plain, 
        $category, $status, $word_count, $metadata, $ai_settings);
    
    $success = mysqli_stmt_execute($stmt);
    $project_id = mysqli_insert_id($dblink);
    mysqli_stmt_close($stmt);
    
    if ($success) {
        flog(LEVEL_INFO, "New project created: $project_id for user $user_id", 'sql');
        return $project_id;
    }
    
    return false;
}

/**
 * Soft delete a writing project
 * 
 * @param int $project_id Project ID
 * @param int $user_id User ID
 * @return bool Success status
 */
function deleteWritingProject($project_id, $user_id) {
    global $dblink;
    
    mysqli_begin_transaction($dblink);
    
    try {
        // Soft delete project
        $sql = "UPDATE writing_projects SET deleted_at = NOW() 
                WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "ii", $project_id, $user_id);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);
        
        if ($affected === 0) {
            throw new Exception('Project not found or already deleted');
        }
        
        // Soft delete related sections
        $sql = "UPDATE writing_project_sections SET deleted_at = NOW() 
                WHERE project_id = ? AND deleted_at IS NULL";
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $project_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        // Soft delete related annotations
        $sql = "UPDATE writing_project_annotations SET deleted_at = NOW() 
                WHERE project_id = ? AND deleted_at IS NULL";
        $stmt = mysqli_prepare($dblink, $sql);
        mysqli_stmt_bind_param($stmt, "i", $project_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        mysqli_commit($dblink);
        flog(LEVEL_INFO, "Project $project_id soft deleted for user $user_id", 'sql');
        return true;
        
    } catch (Exception $e) {
        mysqli_rollback($dblink);
        flog(LEVEL_ERROR, "Failed to delete project $project_id: " . $e->getMessage(), 'sql');
        throw $e;
    }
}

/**
 * Get user's reading annotations for citations
 * 
 * @param int $user_id User ID
 * @param string $search Optional search term
 * @param int $limit Number of results to return
 * @return array Array of annotations from user's reading
 */
function getUserReadingAnnotations($user_id, $search = '', $limit = 50) {
    global $dblink;
    
    $where_conditions = ['un.user_id = ?'];
    $params = [$user_id];
    $param_types = 'i';
    
    if (!empty($search)) {
        $where_conditions[] = '(un.note_content LIKE ? OR b.title LIKE ?)';
        $search_param = '%' . $search . '%';
        $params[] = $search_param;
        $params[] = $search_param;
        $param_types .= 'ss';
    }
    
    $where_clause = implode(' AND ', $where_conditions);
    
    $sql = "SELECT un.note_content, un.note_type, un.page_number, un.created_at,
                   b.title as book_title, b.author, b.publication_year
            FROM user_notes un
            JOIN books b ON un.book_id = b.id
            WHERE $where_clause
            ORDER BY un.created_at DESC
            LIMIT ?";
    
    $params[] = $limit;
    $param_types .= 'i';
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        flog(LEVEL_ERROR, 'Database prepare failed in getUserReadingAnnotations: ' . mysqli_error($dblink), 'sql');
        return [];
    }
    
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $annotations = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    return $annotations;
}

/**
 * Check if project content has conflicts (for auto-save)
 * 
 * @param int $project_id Project ID
 * @param string $last_modified_client Client's last modified timestamp
 * @return bool True if there are conflicts
 */
function checkContentConflicts($project_id, $last_modified_client) {
    global $dblink;
    
    $sql = "SELECT last_modified FROM writing_projects 
            WHERE id = ? AND deleted_at IS NULL";
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "i", $project_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $project = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$project) {
        return true; // Project not found = conflict
    }
    
    $server_modified = strtotime($project['last_modified']);
    $client_modified = strtotime($last_modified_client);
    
    // If server version is newer than client version, there's a conflict
    return $server_modified > $client_modified;
}

/**
 * Get writing project statistics
 * 
 * @param int $user_id User ID
 * @return array Statistics about user's writing projects
 */
function getWritingProjectStats($user_id) {
    global $dblink;
    
    $sql = "SELECT 
                COUNT(*) as total_projects,
                COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_projects,
                COUNT(CASE WHEN status = 'active' THEN 1 END) as active_projects,
                COUNT(CASE WHEN status = 'draft' THEN 1 END) as draft_projects,
                SUM(word_count) as total_words,
                AVG(word_count) as avg_words_per_project
            FROM writing_projects 
            WHERE user_id = ? AND deleted_at IS NULL";
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $stats = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $stats;
}
?>