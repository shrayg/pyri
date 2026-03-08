<?php

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/../config/config.inc.php';
include __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/transaction_helpers.php';

$response = ['success' => false, 'message' => '', 'data' => []];

$userId = JWTAuth::requireAuth();

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($action) {
        case 'get_plan':
            if ($method === 'GET') {
                $planId = $_GET['plan_id'] ?? '';

                if (empty($planId)) {
                    http_response_code(400);
                    $response['message'] = 'plan_id is required';
                    echo json_encode($response);
                    exit;
                }

                // Get all items for this user and plan_id, ordered by sort_order
                $items = sqlSelect(
                    "SELECT id, user_id, plan_id, content_type, content_ref, parent_id,
                            sort_order, status, priority, title, description,
                            estimated_time_minutes, actual_time_minutes, target_lattice_nodes,
                            prerequisite_items, created_at, started_at, completed_at
                     FROM study_plan_items
                     WHERE user_id = ? AND plan_id = ?
                     ORDER BY sort_order ASC, id ASC",
                    'is',
                    [$userId, $planId]
                );

                // Parse JSON fields
                foreach ($items as &$item) {
                    $item['content_ref'] = json_decode($item['content_ref'] ?? '{}', true);
                    $item['target_lattice_nodes'] = json_decode($item['target_lattice_nodes'] ?? '[]', true);
                    $item['prerequisite_items'] = json_decode($item['prerequisite_items'] ?? '[]', true);
                }

                $response['success'] = true;
                $response['data'] = [
                    'plan_id' => $planId,
                    'items' => $items
                ];
                flog(LEVEL_DEBUG, "Retrieved " . count($items) . " items for plan: $planId", 'api');
            }
            break;

        case 'get_item':
            if ($method === 'GET') {
                $itemId = (int)($_GET['id'] ?? 0);

                if ($itemId <= 0) {
                    http_response_code(400);
                    $response['message'] = 'Valid item id is required';
                    echo json_encode($response);
                    exit;
                }

                // Get single item, verify user owns it
                $item = sqlSelect1(
                    "SELECT id, user_id, plan_id, content_type, content_ref, parent_id,
                            sort_order, status, priority, title, description,
                            estimated_time_minutes, actual_time_minutes, target_lattice_nodes,
                            prerequisite_items, created_at, started_at, completed_at
                     FROM study_plan_items
                     WHERE id = ? AND user_id = ?",
                    'ii',
                    [$itemId, $userId]
                );

                if (!$item) {
                    http_response_code(404);
                    $response['message'] = 'Item not found or access denied';
                    echo json_encode($response);
                    exit;
                }

                // Parse JSON fields
                $item['content_ref'] = json_decode($item['content_ref'] ?? '{}', true);
                $item['target_lattice_nodes'] = json_decode($item['target_lattice_nodes'] ?? '[]', true);
                $item['prerequisite_items'] = json_decode($item['prerequisite_items'] ?? '[]', true);

                $response['success'] = true;
                $response['data'] = $item;
                flog(LEVEL_DEBUG, "Retrieved item: $itemId", 'api');
            }
            break;

        case 'create_item':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);

                // Required fields
                $planId = $input['plan_id'] ?? '';
                $title = $input['title'] ?? '';
                $contentType = $input['content_type'] ?? '';

                if (empty($planId) || empty($title) || empty($contentType)) {
                    http_response_code(400);
                    $response['message'] = 'plan_id, title, and content_type are required';
                    echo json_encode($response);
                    exit;
                }

                // Validate content_type
                $validTypes = ['book_chapter', 'paper', 'lecture', 'podcast', 'concept'];
                if (!in_array($contentType, $validTypes)) {
                    http_response_code(400);
                    $response['message'] = 'Invalid content_type. Must be one of: ' . implode(', ', $validTypes);
                    echo json_encode($response);
                    exit;
                }

                // Optional fields
                $description = $input['description'] ?? null;
                $parentId = !empty($input['parent_id']) ? (int)$input['parent_id'] : null;
                $sortOrder = isset($input['sort_order']) ? (int)$input['sort_order'] : 0;
                $priority = $input['priority'] ?? 'medium';
                $estimatedTimeMinutes = !empty($input['estimated_time_minutes']) ? (int)$input['estimated_time_minutes'] : null;

                // Validate priority
                $validPriorities = ['critical', 'high', 'medium', 'low', 'someday'];
                if (!in_array($priority, $validPriorities)) {
                    $priority = 'medium';
                }

                // JSON fields
                $contentRef = isset($input['content_ref']) ? json_encode($input['content_ref']) : null;
                $targetLatticeNodes = isset($input['target_lattice_nodes']) ? json_encode($input['target_lattice_nodes']) : null;
                $prerequisiteItems = isset($input['prerequisite_items']) ? json_encode($input['prerequisite_items']) : null;

                $insertId = sqlQuery(
                    "INSERT INTO study_plan_items
                     (user_id, plan_id, content_type, content_ref, parent_id, sort_order,
                      status, priority, title, description, estimated_time_minutes,
                      target_lattice_nodes, prerequisite_items, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, 'not_started', ?, ?, ?, ?, ?, ?, NOW())",
                    'isssiisssiss',
                    [
                        $userId, $planId, $contentType, $contentRef, $parentId, $sortOrder,
                        $priority, $title, $description, $estimatedTimeMinutes,
                        $targetLatticeNodes, $prerequisiteItems
                    ]
                );

                // Fetch the created item
                $item = sqlSelect1(
                    "SELECT id, user_id, plan_id, content_type, content_ref, parent_id,
                            sort_order, status, priority, title, description,
                            estimated_time_minutes, actual_time_minutes, target_lattice_nodes,
                            prerequisite_items, created_at, started_at, completed_at
                     FROM study_plan_items
                     WHERE id = ?",
                    'i',
                    [$insertId]
                );

                // Parse JSON fields
                $item['content_ref'] = json_decode($item['content_ref'] ?? '{}', true);
                $item['target_lattice_nodes'] = json_decode($item['target_lattice_nodes'] ?? '[]', true);
                $item['prerequisite_items'] = json_decode($item['prerequisite_items'] ?? '[]', true);

                $response['success'] = true;
                $response['data'] = $item;
                $response['message'] = 'Study plan item created successfully';
                flog(LEVEL_INFO, "Created study plan item: $insertId for plan: $planId", 'api');
            }
            break;

        case 'update_item':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);

                $itemId = (int)($input['id'] ?? 0);

                if ($itemId <= 0) {
                    http_response_code(400);
                    $response['message'] = 'Valid item id is required';
                    echo json_encode($response);
                    exit;
                }

                // Verify user owns the item
                $existing = sqlSelect1(
                    "SELECT id, status FROM study_plan_items WHERE id = ? AND user_id = ?",
                    'ii',
                    [$itemId, $userId]
                );

                if (!$existing) {
                    http_response_code(404);
                    $response['message'] = 'Item not found or access denied';
                    echo json_encode($response);
                    exit;
                }

                // Build update query dynamically based on provided fields
                $updates = [];
                $types = '';
                $params = [];

                if (isset($input['title'])) {
                    $updates[] = 'title = ?';
                    $types .= 's';
                    $params[] = $input['title'];
                }

                if (isset($input['description'])) {
                    $updates[] = 'description = ?';
                    $types .= 's';
                    $params[] = $input['description'];
                }

                if (isset($input['content_type'])) {
                    $validTypes = ['book_chapter', 'paper', 'lecture', 'podcast', 'concept'];
                    if (in_array($input['content_type'], $validTypes)) {
                        $updates[] = 'content_type = ?';
                        $types .= 's';
                        $params[] = $input['content_type'];
                    }
                }

                if (isset($input['content_ref'])) {
                    $updates[] = 'content_ref = ?';
                    $types .= 's';
                    $params[] = json_encode($input['content_ref']);
                }

                if (isset($input['parent_id'])) {
                    $updates[] = 'parent_id = ?';
                    $types .= 'i';
                    $params[] = !empty($input['parent_id']) ? (int)$input['parent_id'] : null;
                }

                if (isset($input['sort_order'])) {
                    $updates[] = 'sort_order = ?';
                    $types .= 'i';
                    $params[] = (int)$input['sort_order'];
                }

                if (isset($input['priority'])) {
                    $validPriorities = ['critical', 'high', 'medium', 'low', 'someday'];
                    if (in_array($input['priority'], $validPriorities)) {
                        $updates[] = 'priority = ?';
                        $types .= 's';
                        $params[] = $input['priority'];
                    }
                }

                if (isset($input['estimated_time_minutes'])) {
                    $updates[] = 'estimated_time_minutes = ?';
                    $types .= 'i';
                    $params[] = !empty($input['estimated_time_minutes']) ? (int)$input['estimated_time_minutes'] : null;
                }

                if (isset($input['actual_time_minutes'])) {
                    $updates[] = 'actual_time_minutes = ?';
                    $types .= 'i';
                    $params[] = !empty($input['actual_time_minutes']) ? (int)$input['actual_time_minutes'] : null;
                }

                if (isset($input['target_lattice_nodes'])) {
                    $updates[] = 'target_lattice_nodes = ?';
                    $types .= 's';
                    $params[] = json_encode($input['target_lattice_nodes']);
                }

                if (isset($input['prerequisite_items'])) {
                    $updates[] = 'prerequisite_items = ?';
                    $types .= 's';
                    $params[] = json_encode($input['prerequisite_items']);
                }

                // Handle status changes with timestamp updates
                if (isset($input['status'])) {
                    $validStatuses = ['not_started', 'in_progress', 'completed', 'skipped'];
                    if (in_array($input['status'], $validStatuses)) {
                        $updates[] = 'status = ?';
                        $types .= 's';
                        $params[] = $input['status'];

                        // Auto-set timestamps based on status change
                        if ($input['status'] === 'in_progress' && $existing['status'] !== 'in_progress') {
                            $updates[] = 'started_at = NOW()';
                        }
                        if ($input['status'] === 'completed' && $existing['status'] !== 'completed') {
                            $updates[] = 'completed_at = NOW()';
                        }
                    }
                }

                if (empty($updates)) {
                    http_response_code(400);
                    $response['message'] = 'No valid fields to update';
                    echo json_encode($response);
                    exit;
                }

                // Add item ID to params
                $types .= 'i';
                $params[] = $itemId;

                $query = "UPDATE study_plan_items SET " . implode(', ', $updates) . " WHERE id = ?";
                sqlQuery($query, $types, $params);

                // Fetch updated item
                $item = sqlSelect1(
                    "SELECT id, user_id, plan_id, content_type, content_ref, parent_id,
                            sort_order, status, priority, title, description,
                            estimated_time_minutes, actual_time_minutes, target_lattice_nodes,
                            prerequisite_items, created_at, started_at, completed_at
                     FROM study_plan_items
                     WHERE id = ?",
                    'i',
                    [$itemId]
                );

                // Parse JSON fields
                $item['content_ref'] = json_decode($item['content_ref'] ?? '{}', true);
                $item['target_lattice_nodes'] = json_decode($item['target_lattice_nodes'] ?? '[]', true);
                $item['prerequisite_items'] = json_decode($item['prerequisite_items'] ?? '[]', true);

                $response['success'] = true;
                $response['data'] = $item;
                $response['message'] = 'Study plan item updated successfully';
                flog(LEVEL_INFO, "Updated study plan item: $itemId", 'api');
            }
            break;

        case 'delete_item':
            if ($method === 'DELETE') {
                $itemId = (int)($_GET['id'] ?? 0);

                if ($itemId <= 0) {
                    http_response_code(400);
                    $response['message'] = 'Valid item id is required';
                    echo json_encode($response);
                    exit;
                }

                // Verify user owns the item
                $existing = sqlSelect1(
                    "SELECT id FROM study_plan_items WHERE id = ? AND user_id = ?",
                    'ii',
                    [$itemId, $userId]
                );

                if (!$existing) {
                    http_response_code(404);
                    $response['message'] = 'Item not found or access denied';
                    echo json_encode($response);
                    exit;
                }

                // Delete item (cascade handles children via FK)
                sqlQuery(
                    "DELETE FROM study_plan_items WHERE id = ?",
                    'i',
                    [$itemId]
                );

                $response['success'] = true;
                $response['message'] = 'Study plan item deleted successfully';
                flog(LEVEL_INFO, "Deleted study plan item: $itemId", 'api');
            }
            break;

        case 'reorder_items':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);

                $items = $input['items'] ?? [];

                if (empty($items) || !is_array($items)) {
                    http_response_code(400);
                    $response['message'] = 'items array is required';
                    echo json_encode($response);
                    exit;
                }

                // Verify all items belong to the user and update in a transaction
                $result = executeInTransaction(function($db) use ($items, $userId) {
                    foreach ($items as $item) {
                        $itemId = (int)($item['id'] ?? 0);
                        $sortOrder = (int)($item['sort_order'] ?? 0);

                        if ($itemId <= 0) {
                            throw new Exception("Invalid item id in reorder request");
                        }

                        // Verify ownership
                        $existing = sqlSelect1(
                            "SELECT id FROM study_plan_items WHERE id = ? AND user_id = ?",
                            'ii',
                            [$itemId, $userId]
                        );

                        if (!$existing) {
                            throw new Exception("Item $itemId not found or access denied");
                        }

                        // Update sort order
                        sqlQuery(
                            "UPDATE study_plan_items SET sort_order = ? WHERE id = ?",
                            'ii',
                            [$sortOrder, $itemId]
                        );
                    }

                    return count($items);
                });

                $response['success'] = true;
                $response['message'] = "Reordered $result items successfully";
                flog(LEVEL_INFO, "Reordered $result study plan items", 'api');
            }
            break;

        default:
            http_response_code(400);
            $response['message'] = 'Invalid action';
            flog(LEVEL_WARNING, "Invalid action requested: $action", 'api');
    }

    echo json_encode($response);

} catch (Exception $e) {
    flog(LEVEL_ERROR, "Study Plan API error: " . $e->getMessage(), 'api');
    http_response_code(500);
    $response['message'] = $e->getMessage();
    echo json_encode($response);
}
