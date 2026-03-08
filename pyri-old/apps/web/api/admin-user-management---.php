<?php
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include '../config/config.inc.php';
include '../api/shared/db.inc.php';

$response = ['success' => false, 'message' => '', 'data' => []];

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];
    
    switch ($action) {
        case 'list':
            if ($method === 'GET') {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(100, max(10, (int)($_GET['limit'] ?? 10)));
                $offset = ($page - 1) * $limit;
                $search = $_GET['search'] ?? '';
                $roleFilter = $_GET['role'] ?? '';
                $statusFilter = $_GET['status'] ?? '';
                $sortBy = $_GET['sort'] ?? 'id';
                $sortDir = strtoupper($_GET['dir'] ?? 'DESC');
                
                // Validate sort direction
                if (!in_array($sortDir, ['ASC', 'DESC'])) {
                    $sortDir = 'DESC';
                }
                
                // Validate sort column and map to actual database columns
                $sortColumns = [
                    'id' => 'u.id',
                    'name' => 'u.first_name',
                    'email' => 'u.email',
                    'role' => 'ur.name',
                    'status' => 'u.status',
                    'last_login' => 'u.last_login',
                    'created_at' => 'u.created_at'
                ];
                
                $sortColumn = $sortColumns[$sortBy] ?? 'u.id';
                
                $whereClause = '1=1';
                $params = [];
                $types = '';
                
                if (!empty($search)) {
                    $whereClause .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)';
                    $searchParam = '%' . $search . '%';
                    $params[] = $searchParam;
                    $params[] = $searchParam;
                    $params[] = $searchParam;
                    $types .= 'sss';
                }
                
                if (!empty($roleFilter) && $roleFilter !== 'all') {
                    $whereClause .= ' AND ur.name = ?';
                    $params[] = $roleFilter;
                    $types .= 's';
                }
                
                if (!empty($statusFilter) && $statusFilter !== 'all') {
                    $whereClause .= ' AND u.status = ?';
                    $params[] = $statusFilter;
                    $types .= 's';
                }
                
                $countQuery = "SELECT COUNT(*) as total FROM users u JOIN user_roles ur ON u.role_id = ur.id WHERE $whereClause";
                $countResult = sqlSelect1($countQuery, $types, $params);
                $total = $countResult['total'] ?? 0;
                
                $query = "SELECT u.id, u.first_name, u.last_name, u.email, ur.name as role, u.status, u.last_login, u.created_at 
                         FROM users u 
                         JOIN user_roles ur ON u.role_id = ur.id 
                         WHERE $whereClause 
                         ORDER BY $sortColumn $sortDir 
                         LIMIT ? OFFSET ?";
                $params[] = $limit;
                $params[] = $offset;
                $types .= 'ii';
                
                $users = sqlSelect($query, $types, $params);
                
                $response['success'] = true;
                $response['data'] = [
                    'users' => $users,
                    'pagination' => [
                        'current_page' => $page,
                        'per_page' => $limit,
                        'total' => $total,
                        'total_pages' => ceil($total / $limit)
                    ],
                    'sorting' => [
                        'column' => $sortBy,
                        'direction' => $sortDir
                    ]
                ];
            }
            break;
            
        case 'suspend':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $userId = $input['user_id'] ?? 0;
                
                if ($userId > 0) {
                    // Begin transaction for user suspension (status update + activity log)
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // Verify user exists before suspension
                        $userCheck = sqlSelect1("SELECT id, status FROM users WHERE id = ?", 'i', [$userId]);
                        if (!$userCheck) {
                            throw new Exception('User not found');
                        }
                        
                        if ($userCheck['status'] === 'suspended') {
                            throw new Exception('User is already suspended');
                        }
                        
                        // Update user status
                        $query = "UPDATE users SET status = 'suspended', updated_at = NOW() WHERE id = ?";
                        sqlQuery($query, 'i', [$userId]);
                        
                        // Log activity
                        $activityQuery = "INSERT INTO user_activity_log (user_id, action, description, ip_address, created_at) VALUES (?, 'suspended', 'User account suspended by admin', ?, NOW())";
                        sqlQuery($activityQuery, 'is', [$userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                        
                        // Commit transaction
                        mysqli_commit($dblink);
                        
                        $response['success'] = true;
                        $response['message'] = 'User suspended successfully';
                        flog(LEVEL_INFO, "User $userId suspended by admin", 'admin');
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        $response['message'] = $e->getMessage();
                        flog(LEVEL_ERROR, "Failed to suspend user $userId: " . $e->getMessage(), 'admin');
                    }
                }
            }
            break;
            
        case 'reactivate':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $userId = $input['user_id'] ?? 0;
                
                if ($userId > 0) {
                    // Begin transaction for user reactivation (status update + activity log)
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // Verify user exists and is suspended before reactivation
                        $userCheck = sqlSelect1("SELECT id, status FROM users WHERE id = ?", 'i', [$userId]);
                        if (!$userCheck) {
                            throw new Exception('User not found');
                        }
                        
                        if ($userCheck['status'] === 'active') {
                            throw new Exception('User is already active');
                        }
                        
                        // Update user status
                        $query = "UPDATE users SET status = 'active', updated_at = NOW() WHERE id = ?";
                        sqlQuery($query, 'i', [$userId]);
                        
                        // Log activity
                        $activityQuery = "INSERT INTO user_activity_log (user_id, action, description, ip_address, created_at) VALUES (?, 'reactivated', 'User account reactivated by admin', ?, NOW())";
                        sqlQuery($activityQuery, 'is', [$userId, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                        
                        // Commit transaction
                        mysqli_commit($dblink);
                        
                        $response['success'] = true;
                        $response['message'] = 'User reactivated successfully';
                        flog(LEVEL_INFO, "User $userId reactivated by admin", 'admin');
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        $response['message'] = $e->getMessage();
                        flog(LEVEL_ERROR, "Failed to reactivate user $userId: " . $e->getMessage(), 'admin');
                    }
                }
            }
            break;
            
        case 'promote':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $userId = $input['user_id'] ?? 0;
                $newRole = $input['role'] ?? '';
                
                if ($userId > 0 && !empty($newRole)) {
                    // Begin transaction for role change (role validation + user update + activity log)
                    mysqli_begin_transaction($dblink);
                    
                    try {
                        // Verify user exists
                        $userCheck = sqlSelect1("SELECT id, role_id FROM users WHERE id = ?", 'i', [$userId]);
                        if (!$userCheck) {
                            throw new Exception('User not found');
                        }
                        
                        // Verify role exists
                        $roleQuery = "SELECT id, name FROM user_roles WHERE name = ?";
                        $roleResult = sqlSelect1($roleQuery, 's', [$newRole]);
                        if (!$roleResult) {
                            throw new Exception('Invalid role specified');
                        }
                        
                        $roleId = $roleResult['id'];
                        
                        // Check if user already has this role
                        if ($userCheck['role_id'] == $roleId) {
                            throw new Exception('User already has this role');
                        }
                        
                        // Update user role
                        $query = "UPDATE users SET role_id = ?, updated_at = NOW() WHERE id = ?";
                        sqlQuery($query, 'ii', [$roleId, $userId]);
                        
                        // Log activity
                        $activityQuery = "INSERT INTO user_activity_log (user_id, action, description, ip_address, created_at) VALUES (?, 'role_changed', ?, ?, NOW())";
                        $description = "User role changed to {$newRole} by admin";
                        sqlQuery($activityQuery, 'iss', [$userId, $description, $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                        
                        // Commit transaction
                        mysqli_commit($dblink);
                        
                        $response['success'] = true;
                        $response['message'] = 'User role updated successfully';
                        flog(LEVEL_INFO, "User $userId role changed to $newRole by admin", 'admin');
                        
                    } catch (Exception $e) {
                        // Rollback transaction on error
                        mysqli_rollback($dblink);
                        $response['message'] = $e->getMessage();
                        flog(LEVEL_ERROR, "Failed to change role for user $userId: " . $e->getMessage(), 'admin');
                    }
                }
            }
            break;
            
        case 'roles':
            if ($method === 'GET') {
                $query = "SELECT name, description FROM user_roles ORDER BY name";
                $roles = sqlSelect($query);
                
                $response['success'] = true;
                $response['data'] = $roles;
            }
            break;
            
        case 'user':
            if ($method === 'GET') {
                $userId = $_GET['id'] ?? 0;
                
                if ($userId > 0) {
                    $query = "SELECT u.id, u.first_name, u.last_name, u.email, ur.name as role, u.status, u.last_login, u.created_at 
                             FROM users u 
                             JOIN user_roles ur ON u.role_id = ur.id 
                             WHERE u.id = ?";
                    $user = sqlSelect1($query, 'i', [$userId]);
                    
                    if ($user) {
                        $response['success'] = true;
                        $response['data'] = $user;
                    } else {
                        $response['message'] = 'User not found';
                    }
                }
            }
            break;
            
        case 'activity':
            if ($method === 'GET') {
                $userId = $_GET['user_id'] ?? 0;
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(100, max(10, (int)($_GET['limit'] ?? 20)));
                $offset = ($page - 1) * $limit;
                
                if ($userId > 0) {
                    $countQuery = "SELECT COUNT(*) as total FROM user_activity_log WHERE user_id = ?";
                    $countResult = sqlSelect1($countQuery, 'i', [$userId]);
                    $total = $countResult['total'] ?? 0;
                    
                    $query = "SELECT action, description, ip_address, created_at 
                             FROM user_activity_log 
                             WHERE user_id = ? 
                             ORDER BY created_at DESC 
                             LIMIT ? OFFSET ?";
                    $activities = sqlSelect($query, 'iii', [$userId, $limit, $offset]);
                    
                    $response['success'] = true;
                    $response['data'] = [
                        'activities' => $activities,
                        'pagination' => [
                            'current_page' => $page,
                            'per_page' => $limit,
                            'total' => $total,
                            'total_pages' => ceil($total / $limit)
                        ]
                    ];
                }
            }
            break;
            
        case 'find_user_page':
            if ($method === 'GET') {
                $userId = $_GET['user_id'] ?? 0;
                $limit = min(100, max(10, (int)($_GET['limit'] ?? 10)));
                $search = $_GET['search'] ?? '';
                $roleFilter = $_GET['role'] ?? '';
                $statusFilter = $_GET['status'] ?? '';
                $sortBy = $_GET['sort'] ?? 'id';
                $sortDir = strtoupper($_GET['dir'] ?? 'DESC');
                
                if ($userId > 0) {
                    // Validate sort direction
                    if (!in_array($sortDir, ['ASC', 'DESC'])) {
                        $sortDir = 'DESC';
                    }
                    
                    // Validate sort column
                    $sortColumns = [
                        'id' => 'u.id',
                        'name' => 'u.first_name',
                        'email' => 'u.email',
                        'role' => 'ur.name',
                        'status' => 'u.status',
                        'last_login' => 'u.last_login',
                        'created_at' => 'u.created_at'
                    ];
                    
                    $sortColumn = $sortColumns[$sortBy] ?? 'u.id';
                    
                    $whereClause = '1=1';
                    $params = [];
                    $types = '';
                    
                    if (!empty($search)) {
                        $whereClause .= ' AND (u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?)';
                        $searchParam = '%' . $search . '%';
                        $params[] = $searchParam;
                        $params[] = $searchParam;
                        $params[] = $searchParam;
                        $types .= 'sss';
                    }
                    
                    if (!empty($roleFilter) && $roleFilter !== 'all') {
                        $whereClause .= ' AND ur.name = ?';
                        $params[] = $roleFilter;
                        $types .= 's';
                    }
                    
                    if (!empty($statusFilter) && $statusFilter !== 'all') {
                        $whereClause .= ' AND u.status = ?';
                        $params[] = $statusFilter;
                        $types .= 's';
                    }
                    
                    // Count users that come before this user in the sorted list
                    $countParams = $params;
                    $countTypes = $types;
                    
                    if ($sortDir === 'DESC') {
                        $countWhereClause = $whereClause . " AND ($sortColumn > (SELECT $sortColumn FROM users u2 JOIN user_roles ur2 ON u2.role_id = ur2.id WHERE u2.id = ?))";
                    } else {
                        $countWhereClause = $whereClause . " AND ($sortColumn < (SELECT $sortColumn FROM users u2 JOIN user_roles ur2 ON u2.role_id = ur2.id WHERE u2.id = ?))";
                    }
                    
                    $countParams[] = $userId;
                    $countTypes .= 'i';
                    
                    $countQuery = "SELECT COUNT(*) as position FROM users u JOIN user_roles ur ON u.role_id = ur.id WHERE $countWhereClause";
                    $countResult = sqlSelect1($countQuery, $countTypes, $countParams);
                    $position = ($countResult['position'] ?? 0) + 1;
                    
                    $page = ceil($position / $limit);
                    
                    $response['success'] = true;
                    $response['data'] = [
                        'page' => max(1, $page),
                        'position' => $position
                    ];
                }
            }
            break;
            
        default:
            $response['message'] = 'Invalid action';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Database error: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Admin user management error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>