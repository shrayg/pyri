<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';

require_once __DIR__ . '/../vendor/autoload.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    // Get authenticated user ID - requires valid authentication
    require_once __DIR__ . '/shared/jwt-auth.inc.php';
    $userId = JWTAuth::requireAuth();

    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? '';

    switch ($action) {
        case 'create_mark':
            // Create a new mark
            if ($method !== 'POST') {
                throw new Exception('POST request required');
            }

            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input) {
                throw new Exception('Invalid JSON input');
            }

            // Validate required fields
            if (empty($input['book_id'])) {
                throw new Exception('book_id is required');
            }
            if (empty($input['created_at'])) {
                throw new Exception('created_at is required');
            }

            // Check if user has access to this book
            $accessQuery = "SELECT b.id
                            FROM books b
                            LEFT JOIN user_book_access uba ON b.id = uba.book_id AND uba.user_id = ? AND uba.deleted_at IS NULL
                            WHERE b.id = ? AND (
                                (b.book_type = 'public_domain') OR
                                (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased'))
                            )
                            LIMIT 1";

            $bookResult = sqlSelect($accessQuery, 'iii', [$userId, $input['book_id'], $userId]);
            if (empty($bookResult)) {
                flog(LEVEL_ERROR, "Book access failed for user $userId, book {$input['book_id']}", 'MARKS');
                throw new Exception('Book not found or access denied');
            }

            // Prepare mark data
            $sessionId = $input['session_id'] ?? null;
            $bookId = $input['book_id'];
            $chapterId = $input['chapter_id'] ?? null;
            $paragraphIndex = $input['paragraph_index'] ?? null;
            $characterOffset = $input['character_offset'] ?? null;
            $surroundingContent = isset($input['surrounding_content']) ? substr($input['surrounding_content'], 0, 500) : null;
            $heartbeatState = $input['heartbeat_state'] ?? null;
            $loadScore = $input['load_score'] ?? null;
            $gapDiagnosis = $input['gap_diagnosis'] ?? null;
            $bridgeConcept = $input['bridge_concept'] ?? null;
            $createdAt = $input['created_at'];

            // Insert into marks table
            $insertMarkQuery = "INSERT INTO marks (
                user_id, session_id, book_id, chapter_id, paragraph_index,
                character_offset, surrounding_content, heartbeat_state, load_score,
                gap_diagnosis, bridge_concept, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $params = [
                $userId,
                $sessionId,
                $bookId,
                $chapterId,
                $paragraphIndex,
                $characterOffset,
                $surroundingContent,
                $heartbeatState,
                $loadScore,
                $gapDiagnosis,
                $bridgeConcept,
                $createdAt
            ];

            global $dblink;
            if (!$dblink) {
                throw new Exception('Database connection not available');
            }

            $stmt = $dblink->prepare($insertMarkQuery);
            if (!$stmt) {
                flog(LEVEL_ERROR, "Failed to prepare mark insert statement: " . $dblink->error, 'MARKS');
                throw new Exception('Failed to prepare statement');
            }

            $stmt->bind_param(
                'isiiiissdsss',
                $params[0],  // user_id
                $params[1],  // session_id
                $params[2],  // book_id
                $params[3],  // chapter_id
                $params[4],  // paragraph_index
                $params[5],  // character_offset
                $params[6],  // surrounding_content
                $params[7],  // heartbeat_state
                $params[8],  // load_score
                $params[9],  // gap_diagnosis
                $params[10], // bridge_concept
                $params[11]  // created_at
            );

            if (!$stmt->execute()) {
                flog(LEVEL_ERROR, "Failed to insert mark: " . $stmt->error, 'MARKS');
                throw new Exception('Failed to create mark');
            }

            $markId = $stmt->insert_id;
            $stmt->close();

            // Build event_data JSON for user_events
            $eventData = [
                'mark_id' => $markId,
                'book_id' => $bookId,
                'chapter_id' => $chapterId,
                'heartbeat_state' => $heartbeatState,
                'load_score' => $loadScore,
                'gap_diagnosis' => $gapDiagnosis,
                'bridge_concept' => $bridgeConcept
            ];

            // Build content_position JSON
            $contentPosition = null;
            if ($chapterId !== null || $paragraphIndex !== null || $characterOffset !== null) {
                $contentPosition = [
                    'chapter_id' => $chapterId,
                    'paragraph_index' => $paragraphIndex,
                    'character_offset' => $characterOffset,
                    'surrounding_content' => $surroundingContent
                ];
            }

            // Insert into user_events table
            $insertEventQuery = "INSERT INTO user_events (
                user_id, session_id, book_id, event_type, event_data, content_position, timestamp
            ) VALUES (?, ?, ?, 'mark', ?, ?, ?)";

            $eventStmt = $dblink->prepare($insertEventQuery);
            if (!$eventStmt) {
                flog(LEVEL_ERROR, "Failed to prepare user_events insert: " . $dblink->error, 'MARKS');
                throw new Exception('Failed to prepare event statement');
            }

            $eventDataJson = json_encode($eventData);
            $contentPositionJson = $contentPosition ? json_encode($contentPosition) : null;

            $eventStmt->bind_param(
                'isisss',
                $userId,
                $sessionId,
                $bookId,
                $eventDataJson,
                $contentPositionJson,
                $createdAt
            );

            if (!$eventStmt->execute()) {
                flog(LEVEL_ERROR, "Failed to insert user_event: " . $eventStmt->error, 'MARKS');
                // Don't throw - mark was created successfully
            }
            $eventStmt->close();

            // Fetch the created mark
            $selectQuery = "SELECT * FROM marks WHERE id = ?";
            $createdMark = sqlSelect1($selectQuery, 'i', [$markId]);

            if (!$createdMark) {
                throw new Exception('Mark created but could not be retrieved');
            }

            flog(LEVEL_INFO, "Created mark $markId for user $userId, book $bookId", 'MARKS');

            $response = [
                'success' => true,
                'data' => $createdMark
            ];
            break;

        case 'get_marks':
            // Get marks for this user, filtered by book_id or session_id
            $bookId = $_GET['book_id'] ?? null;
            $sessionId = $_GET['session_id'] ?? null;
            $resolvedFilter = isset($_GET['resolved']) ? filter_var($_GET['resolved'], FILTER_VALIDATE_BOOLEAN) : null;

            if (!$bookId && !$sessionId) {
                throw new Exception('Either book_id or session_id is required');
            }

            $conditions = ['user_id = ?'];
            $params = [$userId];
            $types = 'i';

            if ($bookId) {
                $conditions[] = 'book_id = ?';
                $params[] = $bookId;
                $types .= 'i';
            }

            if ($sessionId) {
                $conditions[] = 'session_id = ?';
                $params[] = $sessionId;
                $types .= 's';
            }

            if ($resolvedFilter !== null) {
                $conditions[] = 'resolved = ?';
                $params[] = $resolvedFilter ? 1 : 0;
                $types .= 'i';
            }

            $whereClause = implode(' AND ', $conditions);
            $selectQuery = "SELECT * FROM marks WHERE $whereClause ORDER BY created_at DESC";

            $marks = sqlSelect($selectQuery, $types, $params);

            $response = [
                'success' => true,
                'data' => $marks ?? []
            ];
            break;

        case 'resolve_mark':
            // Mark a mark as resolved
            if ($method !== 'POST') {
                throw new Exception('POST request required');
            }

            $input = json_decode(file_get_contents('php://input'), true);
            if (!$input || empty($input['id'])) {
                throw new Exception('Mark id is required');
            }

            $markId = $input['id'];

            // Verify user owns the mark
            $verifyQuery = "SELECT id FROM marks WHERE id = ? AND user_id = ?";
            $existingMark = sqlSelect1($verifyQuery, 'ii', [$markId, $userId]);

            if (!$existingMark) {
                flog(LEVEL_ERROR, "Mark not found or access denied: user $userId, mark $markId", 'MARKS');
                throw new Exception('Mark not found or access denied');
            }

            // Update the mark
            $updateQuery = "UPDATE marks SET resolved = TRUE, resolved_at = NOW() WHERE id = ? AND user_id = ?";
            sqlQuery($updateQuery, 'ii', [$markId, $userId]);

            // Fetch updated mark
            $selectQuery = "SELECT * FROM marks WHERE id = ?";
            $updatedMark = sqlSelect1($selectQuery, 'i', [$markId]);

            flog(LEVEL_INFO, "Resolved mark $markId for user $userId", 'MARKS');

            $response = [
                'success' => true,
                'data' => $updatedMark
            ];
            break;

        case 'delete_mark':
            // Delete a mark
            if ($method !== 'DELETE' && $method !== 'POST') {
                throw new Exception('DELETE or POST request required');
            }

            $markId = $_GET['id'] ?? null;
            if (!$markId) {
                // Try JSON input for POST requests
                $input = json_decode(file_get_contents('php://input'), true);
                $markId = $input['id'] ?? null;
            }

            if (!$markId) {
                throw new Exception('Mark id is required');
            }

            // Verify user owns the mark
            $verifyQuery = "SELECT id FROM marks WHERE id = ? AND user_id = ?";
            $existingMark = sqlSelect1($verifyQuery, 'ii', [$markId, $userId]);

            if (!$existingMark) {
                flog(LEVEL_ERROR, "Mark not found or access denied for delete: user $userId, mark $markId", 'MARKS');
                throw new Exception('Mark not found or access denied');
            }

            // Delete the mark
            $deleteQuery = "DELETE FROM marks WHERE id = ? AND user_id = ?";
            sqlQuery($deleteQuery, 'ii', [$markId, $userId]);

            flog(LEVEL_INFO, "Deleted mark $markId for user $userId", 'MARKS');

            $response = [
                'success' => true,
                'message' => 'Mark deleted successfully'
            ];
            break;

        default:
            throw new Exception('Invalid action');
    }

    echo json_encode($response);

} catch (Exception $e) {
    flog(LEVEL_ERROR, "Marks API error: " . $e->getMessage() . " | Trace: " . $e->getTraceAsString(), 'MARKS');
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
