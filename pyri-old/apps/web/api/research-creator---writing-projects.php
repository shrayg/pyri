<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

include '../config/config.inc.php';
require_once './shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';

$action = $_GET['action'] ?? 'list';

// Use the auth middleware for user authentication
$user_id = JWTAuth::requireAuth();

try {
    switch ($action) {
        case 'list':
            handleListProjects($user_id);
            break;
        case 'get':
            handleGetProject($user_id);
            break;
        case 'create':
            handleCreateProject($user_id);
            break;
        case 'update':
            handleUpdateProject($user_id);
            break;
        case 'delete':
            handleDeleteProject($user_id);
            break;
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error', 'message' => $e->getMessage()]);
}

function handleListProjects($user_id) {
    global $dblink;
    
    $status = $_GET['status'] ?? 'all';
    $sort_by = $_GET['sort_by'] ?? 'updated_at';
    $sort_order = $_GET['sort_order'] ?? 'DESC';
    $limit = min(100, max(1, intval($_GET['limit'] ?? 50)));
    $offset = max(0, intval($_GET['offset'] ?? 0));
    $search = $_GET['search'] ?? '';
    
    $valid_sort_columns = ['title', 'created_at', 'updated_at', 'word_count', 'status'];
    if (!in_array($sort_by, $valid_sort_columns)) {
        $sort_by = 'updated_at';
    }
    
    $where_clause = 'WHERE wp.user_id = ? AND wp.deleted_at IS NULL';
    $params = [$user_id];
    $param_types = 'i';
    
    if ($status !== 'all') {
        $where_clause .= ' AND wp.status = ?';
        $params[] = $status;
        $param_types .= 's';
    }
    
    if (!empty($search)) {
        $where_clause .= ' AND (wp.title LIKE ? OR wp.description LIKE ? OR wp.content LIKE ?)';
        $search_param = '%' . $search . '%';
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $param_types .= 'sss';
    }
    
    $sql = "SELECT wp.*
            FROM writing_projects wp
            $where_clause
            ORDER BY wp.$sort_by $sort_order
            LIMIT ? OFFSET ?";
    
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= 'ii';
    
    $stmt = mysqli_prepare($dblink, $sql);
    if (!$stmt) {
        throw new Exception('Database prepare failed: ' . mysqli_error($dblink));
    }
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $projects = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    
    // Get total count
    $count_sql = "SELECT COUNT(*) as total FROM writing_projects wp $where_clause";
    $count_stmt = mysqli_prepare($dblink, $count_sql);
    if (!$count_stmt) {
        throw new Exception('Database prepare failed for count: ' . mysqli_error($dblink));
    }
    $count_param_types = substr($param_types, 0, -2); // Remove last two parameters (limit/offset)
    $count_params = array_slice($params, 0, -2);
    
    if (!empty($count_params)) {
        mysqli_stmt_bind_param($count_stmt, $count_param_types, ...$count_params);
    }
    
    mysqli_stmt_execute($count_stmt);
    $count_result = mysqli_stmt_get_result($count_stmt);
    $total_count = mysqli_fetch_assoc($count_result)['total'];
    mysqli_stmt_close($count_stmt);
    
    // Convert timestamps to ISO 8601 format with timezone
    // Note: Database times are stored in UTC, but PHP timezone is set to Europe/Prague
    foreach ($projects as &$project) {
        if (isset($project['created_at']) && $project['created_at']) {
            $project['created_at'] = date('c', strtotime($project['created_at'] . ' UTC'));
        }
        if (isset($project['updated_at']) && $project['updated_at']) {
            $project['updated_at'] = date('c', strtotime($project['updated_at'] . ' UTC'));
        }
        if (isset($project['start_date']) && $project['start_date']) {
            $project['start_date'] = date('c', strtotime($project['start_date'] . ' UTC'));
        }
        if (isset($project['completed_date']) && $project['completed_date']) {
            $project['completed_date'] = date('c', strtotime($project['completed_date'] . ' UTC'));
        }
        if (isset($project['last_modified']) && $project['last_modified']) {
            $project['last_modified'] = date('c', strtotime($project['last_modified'] . ' UTC'));
        }
        if (isset($project['deleted_at']) && $project['deleted_at']) {
            $project['deleted_at'] = date('c', strtotime($project['deleted_at'] . ' UTC'));
        }
    }
    
    echo json_encode([
        'success' => true,
        'data' => $projects,
        'pagination' => [
            'total' => $total_count,
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + $limit) < $total_count
        ]
    ]);
}

function handleGetProject($user_id) {
    global $dblink;
    
    $project_id = $_GET['project_id'] ?? null;
    if (!$project_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Project ID required']);
        return;
    }
    
    $sql = "SELECT wp.*, wc.category_name
            FROM writing_projects wp
            LEFT JOIN writing_categories wc ON wp.category = wc.category_name
            WHERE wp.id = ? AND wp.user_id = ? AND wp.deleted_at IS NULL";
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $project = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$project) {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
        return;
    }
    
    // Convert timestamps to ISO 8601 format with timezone
    // Note: Database times are stored in UTC, but PHP timezone is set to Europe/Prague
    if (isset($project['created_at']) && $project['created_at']) {
        $project['created_at'] = date('c', strtotime($project['created_at'] . ' UTC'));
    }
    if (isset($project['updated_at']) && $project['updated_at']) {
        $project['updated_at'] = date('c', strtotime($project['updated_at'] . ' UTC'));
    }
    if (isset($project['start_date']) && $project['start_date']) {
        $project['start_date'] = date('c', strtotime($project['start_date'] . ' UTC'));
    }
    if (isset($project['completed_date']) && $project['completed_date']) {
        $project['completed_date'] = date('c', strtotime($project['completed_date'] . ' UTC'));
    }
    if (isset($project['last_modified']) && $project['last_modified']) {
        $project['last_modified'] = date('c', strtotime($project['last_modified'] . ' UTC'));
    }
    if (isset($project['deleted_at']) && $project['deleted_at']) {
        $project['deleted_at'] = date('c', strtotime($project['deleted_at'] . ' UTC'));
    }
    
    echo json_encode(['success' => true, 'data' => $project]);
}

function handleCreateProject($user_id) {
    global $dblink;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['title'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Title is required']);
        return;
    }
    
    $title = trim($input['title']);
    if (strlen($title) < 3 || strlen($title) > 500) {
        http_response_code(400);
        echo json_encode(['error' => 'Title must be between 3 and 500 characters']);
        return;
    }
    
    $description = trim($input['description'] ?? '');
    if (strlen($description) > 2000) {
        http_response_code(400);
        echo json_encode(['error' => 'Description must be less than 2000 characters']);
        return;
    }
    
    $category = $input['category'] ?? null;
    $content = $input['content'] ?? '';
    $status = $input['status'] ?? 'draft';
    
    // Validate category exists
    if ($category) {
        $category_sql = "SELECT category_name FROM writing_categories WHERE category_name = ?";
        $category_stmt = mysqli_prepare($dblink, $category_sql);
        mysqli_stmt_bind_param($category_stmt, "s", $category);
        mysqli_stmt_execute($category_stmt);
        $category_result = mysqli_stmt_get_result($category_stmt);
        if (!mysqli_fetch_assoc($category_result)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid category']);
            mysqli_stmt_close($category_stmt);
            return;
        }
        mysqli_stmt_close($category_stmt);
    }
    
    $sql = "INSERT INTO writing_projects (user_id, title, description, content, category, status, word_count, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";
    
    $word_count = str_word_count(strip_tags($content));
    
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "issssis", $user_id, $title, $description, $content, $category, $status, $word_count);
    
    if (mysqli_stmt_execute($stmt)) {
        $project_id = mysqli_insert_id($dblink);
        mysqli_stmt_close($stmt);
        
        echo json_encode([
            'success' => true, 
            'data' => ['project_id' => $project_id],
            'message' => 'Project created successfully'
        ]);
    } else {
        mysqli_stmt_close($stmt);
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create project']);
    }
}

function handleUpdateProject($user_id) {
    global $dblink;
    
    $input = json_decode(file_get_contents('php://input'), true);
    $project_id = $_GET['project_id'] ?? null;
    
    if (!$project_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Project ID required']);
        return;
    }
    
    // Verify project ownership
    $check_sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    $check_stmt = mysqli_prepare($dblink, $check_sql);
    mysqli_stmt_bind_param($check_stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (!mysqli_fetch_assoc($check_result)) {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
        mysqli_stmt_close($check_stmt);
        return;
    }
    mysqli_stmt_close($check_stmt);
    
    $update_fields = [];
    $params = [];
    $param_types = '';
    
    if (isset($input['title'])) {
        $title = trim($input['title']);
        if (strlen($title) < 3 || strlen($title) > 500) {
            http_response_code(400);
            echo json_encode(['error' => 'Title must be between 3 and 500 characters']);
            return;
        }
        $update_fields[] = 'title = ?';
        $params[] = $title;
        $param_types .= 's';
    }
    
    if (isset($input['description'])) {
        $description = trim($input['description']);
        if (strlen($description) > 2000) {
            http_response_code(400);
            echo json_encode(['error' => 'Description must be less than 2000 characters']);
            return;
        }
        $update_fields[] = 'description = ?';
        $params[] = $description;
        $param_types .= 's';
    }
    
    if (isset($input['status'])) {
        $valid_statuses = ['draft', 'active', 'completed', 'archived'];
        if (!in_array($input['status'], $valid_statuses)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid status']);
            return;
        }
        $update_fields[] = 'status = ?';
        $params[] = $input['status'];
        $param_types .= 's';
    }
    
    if (empty($update_fields)) {
        http_response_code(400);
        echo json_encode(['error' => 'No fields to update']);
        return;
    }
    
    $update_fields[] = 'updated_at = NOW()';
    $params[] = $project_id;
    $param_types .= 'i';
    
    $sql = "UPDATE writing_projects SET " . implode(', ', $update_fields) . " WHERE id = ?";
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, $param_types, ...$params);
    
    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        echo json_encode(['success' => true, 'message' => 'Project updated successfully']);
    } else {
        mysqli_stmt_close($stmt);
        http_response_code(500);
        echo json_encode(['error' => 'Failed to update project']);
    }
}

function handleDeleteProject($user_id) {
    global $dblink;
    
    $project_id = $_GET['project_id'] ?? null;
    
    if (!$project_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Project ID required']);
        return;
    }
    
    // Verify project ownership
    $check_sql = "SELECT id FROM writing_projects WHERE id = ? AND user_id = ? AND deleted_at IS NULL";
    $check_stmt = mysqli_prepare($dblink, $check_sql);
    mysqli_stmt_bind_param($check_stmt, "ii", $project_id, $user_id);
    mysqli_stmt_execute($check_stmt);
    $check_result = mysqli_stmt_get_result($check_stmt);
    
    if (!mysqli_fetch_assoc($check_result)) {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
        mysqli_stmt_close($check_stmt);
        return;
    }
    mysqli_stmt_close($check_stmt);
    
    // Delete project (foreign key constraints will handle related records)
    $sql = "DELETE FROM writing_projects WHERE id = ?";
    $stmt = mysqli_prepare($dblink, $sql);
    mysqli_stmt_bind_param($stmt, "i", $project_id);

    if (mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);

        // Queue job to delete writing project from chat microservice
        try {
            $jobQueue = new BackgroundJobQueue();
            $jobQueue->queueDeleteWritingProjectJob($project_id);
            flog(LEVEL_INFO, "Queued delete writing project job for project {$project_id}", 'api');
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue delete writing project job for project {$project_id}: " . $e->getMessage(), 'api-error');
            // Continue - deletion from main DB succeeded, microservice sync is async and can be retried
        }

        echo json_encode(['success' => true, 'message' => 'Project deleted successfully']);
    } else {
        mysqli_stmt_close($stmt);
        http_response_code(500);
        echo json_encode(['error' => 'Failed to delete project']);
    }
}

?>