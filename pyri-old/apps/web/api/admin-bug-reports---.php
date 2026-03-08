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
require_once __DIR__ . '/shared/transaction_helpers.php';

$response = ['success' => false, 'message' => '', 'data' => []];

try {
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];

    switch ($action) {
        case 'list':
            if ($method === 'GET') {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $limit = min(100, max(10, (int)($_GET['limit'] ?? 25)));
                $offset = ($page - 1) * $limit;
                $search = $_GET['search'] ?? '';
                $statusFilter = $_GET['status'] ?? '';
                $sortBy = $_GET['sort'] ?? 'created_at';
                $sortDir = strtoupper($_GET['dir'] ?? 'DESC');

                // Validate sort direction
                if (!in_array($sortDir, ['ASC', 'DESC'])) {
                    $sortDir = 'DESC';
                }

                // Validate sort column
                $sortColumns = [
                    'id' => 'id',
                    'name' => 'name',
                    'bug_status' => 'bug_status',
                    'created_at' => 'created_at',
                    'updated_at' => 'updated_at'
                ];

                $sortColumn = $sortColumns[$sortBy] ?? 'created_at';

                $whereClause = '1=1';
                $params = [];
                $types = '';

                if (!empty($search)) {
                    $whereClause .= ' AND (name LIKE ? OR short_summary LIKE ? OR full_description LIKE ?)';
                    $searchParam = '%' . $search . '%';
                    $params[] = $searchParam;
                    $params[] = $searchParam;
                    $params[] = $searchParam;
                    $types .= 'sss';
                }

                if (!empty($statusFilter) && $statusFilter !== 'all') {
                    $whereClause .= ' AND bug_status = ?';
                    $params[] = $statusFilter;
                    $types .= 's';
                }

                $countQuery = "SELECT COUNT(*) as total FROM bug_reports WHERE $whereClause";
                $countResult = sqlSelect1($countQuery, $types, $params);
                $total = $countResult['total'] ?? 0;

                $query = "SELECT id, name, short_summary, full_description, screenshot_path, url, bug_status,
                                 resolution_summary, created_at, updated_at, metadata
                         FROM bug_reports
                         WHERE $whereClause
                         ORDER BY $sortColumn $sortDir
                         LIMIT ? OFFSET ?";
                $params[] = $limit;
                $params[] = $offset;
                $types .= 'ii';

                $bugReports = sqlSelect($query, $types, $params);

                // Parse JSON metadata
                foreach ($bugReports as &$report) {
                    if (!empty($report['metadata'])) {
                        $report['metadata'] = json_decode($report['metadata'], true);
                    }
                }

                $response['success'] = true;
                $response['data'] = [
                    'bug_reports' => $bugReports,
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

        case 'get':
            if ($method === 'GET') {
                $id = (int)($_GET['id'] ?? 0);

                if ($id > 0) {
                    $query = "SELECT * FROM bug_reports WHERE id = ?";
                    $report = sqlSelect1($query, 'i', [$id]);

                    if ($report) {
                        // Parse JSON metadata
                        if (!empty($report['metadata'])) {
                            $report['metadata'] = json_decode($report['metadata'], true);
                        }

                        $response['success'] = true;
                        $response['data'] = $report;
                    } else {
                        $response['message'] = 'Bug report not found';
                    }
                } else {
                    $response['message'] = 'Invalid bug report ID';
                }
            }
            break;

        case 'create':
            if ($method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);

                $name = $input['name'] ?? '';
                $shortSummary = $input['short_summary'] ?? null;
                $fullDescription = $input['full_description'] ?? null;
                $metadata = isset($input['metadata']) ? json_encode($input['metadata']) : null;
                $screenshotPath = $input['screenshot_path'] ?? null;
                $url = $input['url'] ?? null;
                $bugStatus = $input['bug_status'] ?? 'unchecked';
                $resolutionSummary = $input['resolution_summary'] ?? null;

                if (empty($name)) {
                    $response['message'] = 'Name is required';
                } else {
                    $result = executeInTransaction(function($pdo) use ($name, $shortSummary, $fullDescription, $metadata, $screenshotPath, $url, $bugStatus, $resolutionSummary) {
                        $query = "INSERT INTO bug_reports (name, short_summary, full_description, metadata, screenshot_path, url, bug_status, resolution_summary, created_at, updated_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())";

                        return sqlQuery($query, 'ssssssss', [$name, $shortSummary, $fullDescription, $metadata, $screenshotPath, $url, $bugStatus, $resolutionSummary]);
                    });

                    if ($result) {
                        $db = getDbConnection();
                        $insertId = ($db instanceof PDO) ? $db->lastInsertId() : $db->insert_id;

                        $response['success'] = true;
                        $response['message'] = 'Bug report created successfully';
                        $response['data'] = ['id' => $insertId];
                        flog(LEVEL_INFO, "Bug report created: $name", 'admin');
                    } else {
                        $response['message'] = 'Failed to create bug report';
                    }
                }
            }
            break;

        case 'update':
            if ($method === 'PUT' || $method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);

                $id = (int)($input['id'] ?? 0);
                $name = $input['name'] ?? '';
                $shortSummary = $input['short_summary'] ?? null;
                $fullDescription = $input['full_description'] ?? null;
                $metadata = isset($input['metadata']) ? json_encode($input['metadata']) : null;
                $screenshotPath = $input['screenshot_path'] ?? null;
                $url = $input['url'] ?? null;
                $bugStatus = $input['bug_status'] ?? 'unchecked';
                $resolutionSummary = $input['resolution_summary'] ?? null;

                if ($id <= 0) {
                    $response['message'] = 'Invalid bug report ID';
                } elseif (empty($name)) {
                    $response['message'] = 'Name is required';
                } else {
                    $result = executeInTransaction(function($pdo) use ($id, $name, $shortSummary, $fullDescription, $metadata, $screenshotPath, $url, $bugStatus, $resolutionSummary) {
                        // Check if report exists
                        $existing = sqlSelect1("SELECT id FROM bug_reports WHERE id = ?", 'i', [$id]);
                        if (!$existing) {
                            throw new Exception('Bug report not found');
                        }

                        $query = "UPDATE bug_reports
                                 SET name = ?, short_summary = ?, full_description = ?, metadata = ?,
                                     screenshot_path = ?, url = ?, bug_status = ?, resolution_summary = ?, updated_at = NOW()
                                 WHERE id = ?";

                        return sqlQuery($query, 'ssssssssi', [$name, $shortSummary, $fullDescription, $metadata, $screenshotPath, $url, $bugStatus, $resolutionSummary, $id]);
                    });

                    if ($result) {
                        $response['success'] = true;
                        $response['message'] = 'Bug report updated successfully';
                        flog(LEVEL_INFO, "Bug report updated: ID=$id", 'admin');
                    } else {
                        $response['message'] = 'Failed to update bug report';
                    }
                }
            }
            break;

        case 'delete':
            if ($method === 'DELETE' || $method === 'POST') {
                $input = json_decode(file_get_contents('php://input'), true);
                $id = (int)($input['id'] ?? $_GET['id'] ?? 0);

                if ($id > 0) {
                    $result = executeInTransaction(function($pdo) use ($id) {
                        // Get screenshot path before deleting
                        $report = sqlSelect1("SELECT screenshot_path FROM bug_reports WHERE id = ?", 'i', [$id]);

                        if (!$report) {
                            throw new Exception('Bug report not found');
                        }

                        // Delete from database
                        $deleteResult = sqlQuery("DELETE FROM bug_reports WHERE id = ?", 'i', [$id]);

                        // Delete screenshot file if exists
                        if (!empty($report['screenshot_path']) && file_exists($report['screenshot_path'])) {
                            if (!unlink($report['screenshot_path'])) {
                                flog(LEVEL_WARNING, "Failed to delete screenshot: " . $report['screenshot_path'], 'api');
                            }
                        }

                        return $deleteResult;
                    });

                    if ($result) {
                        $response['success'] = true;
                        $response['message'] = 'Bug report deleted successfully';
                        flog(LEVEL_INFO, "Bug report deleted: ID=$id", 'admin');
                    } else {
                        $response['message'] = 'Failed to delete bug report';
                    }
                } else {
                    $response['message'] = 'Invalid bug report ID';
                }
            }
            break;

        case 'stats':
            if ($method === 'GET') {
                $stats = [];

                // Count by status
                $statusQuery = "SELECT bug_status, COUNT(*) as count FROM bug_reports GROUP BY bug_status";
                $statusCounts = sqlSelect($statusQuery, '', []);

                foreach ($statusCounts as $row) {
                    $stats[$row['bug_status']] = (int)$row['count'];
                }

                // Total count
                $totalQuery = "SELECT COUNT(*) as total FROM bug_reports";
                $totalResult = sqlSelect1($totalQuery, '', []);
                $stats['total'] = (int)($totalResult['total'] ?? 0);

                $response['success'] = true;
                $response['data'] = $stats;
            }
            break;

        default:
            $response['message'] = 'Invalid action';
            break;
    }

} catch (Exception $e) {
    $response['success'] = false;
    $response['message'] = $e->getMessage();
    flog(LEVEL_ERROR, "Bug reports API error: " . $e->getMessage(), 'api');
}

echo json_encode($response);
