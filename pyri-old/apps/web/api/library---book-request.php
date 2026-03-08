<?php
header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include '../config/config.inc.php';
include '../api/shared/db.inc.php';

$response = ['success' => false, 'message' => '', 'data' => []];

// Get authenticated user ID - requires valid authentication
require_once __DIR__ . '/shared/jwt-auth.inc.php';
$userId = JWTAuth::requireAuth();

try {
    $method = $_SERVER['REQUEST_METHOD'];
    
    if ($method === 'POST') {
        // Handle book request submission
        $title = trim($_POST['title'] ?? '');
        $author = trim($_POST['author'] ?? '');
        $genre = trim($_POST['genre'] ?? '');
        $isbn = trim($_POST['isbn'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $reason = trim($_POST['reason'] ?? '');
        
        // Validate required fields
        if (empty($title) || empty($author)) {
            $response['message'] = 'Title and author are required';
            echo json_encode($response);
            exit;
        }
        
        // Begin transaction for book request submission (table creation + request insertion)
        global $dblink;
        mysqli_begin_transaction($dblink);
        
        try {
            // Check for duplicate request within last 24 hours to prevent spam
            $duplicateCheck = sqlSelect1("SELECT id FROM book_requests 
                                         WHERE user_id = ? AND LOWER(title) = LOWER(?) AND LOWER(author) = LOWER(?) 
                                         AND requested_at > DATE_SUB(NOW(), INTERVAL 1 DAY)", 
                                         'iss', [$userId, $title, $author]);
            
            if ($duplicateCheck) {
                throw new Exception('You have already requested this book within the last 24 hours');
            }
            
            // Create book_requests table if it doesn't exist (DDL operations are auto-committed in MySQL)
            $createTableQuery = "
                CREATE TABLE IF NOT EXISTS book_requests (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    author VARCHAR(255) NOT NULL,
                    genre VARCHAR(100),
                    isbn VARCHAR(20),
                    notes TEXT,
                    reason VARCHAR(100),
                    status ENUM('pending', 'approved', 'rejected', 'fulfilled') DEFAULT 'pending',
                    requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    admin_notes TEXT,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                )
            ";
            
            // Execute table creation (this will auto-commit but doesn't affect our transaction)
            $createResult = mysqli_query($dblink, $createTableQuery);
            if (!$createResult) {
                flog(LEVEL_WARNING, 'Table creation query failed (may already exist): ' . mysqli_error($dblink), 'API');
            }
            
            // Validate book data
            if (strlen($title) > 255) {
                throw new Exception('Book title is too long (maximum 255 characters)');
            }
            
            if (strlen($author) > 255) {
                throw new Exception('Author name is too long (maximum 255 characters)');
            }
            
            if (!empty($isbn) && !preg_match('/^[0-9\-X]+$/', $isbn)) {
                throw new Exception('Invalid ISBN format');
            }
            
            // Insert book request
            $insertQuery = "INSERT INTO book_requests (user_id, title, author, genre, isbn, notes, reason) 
                           VALUES (?, ?, ?, ?, ?, ?, ?)";
            
            $requestId = sqlQuery($insertQuery, 'issssss', [
                $userId, $title, $author, $genre, $isbn, $notes, $reason
            ]);
            
            if (!$requestId) {
                throw new Exception('Failed to insert book request');
            }
            
            // Commit transaction
            mysqli_commit($dblink);
            
            $response['success'] = true;
            $response['message'] = 'Book request submitted successfully';
            $response['data'] = ['request_id' => $requestId];
            
            // Log successful request for admin notification
            flog(LEVEL_INFO, "New book request submitted: '$title' by '$author' from user $userId (ID: $requestId)", 'book_request');
            
        } catch (Exception $e) {
            // Rollback transaction on error
            mysqli_rollback($dblink);
            flog(LEVEL_ERROR, "Failed to submit book request for user $userId: " . $e->getMessage(), 'book_request');
            throw $e;
        }
        
    } else if ($method === 'GET') {
        // Handle getting user's book requests
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(20, max(5, (int)($_GET['limit'] ?? 10)));
        $offset = ($page - 1) * $limit;
        
        // Get total count
        $countQuery = "SELECT COUNT(*) as total FROM book_requests WHERE user_id = ?";
        $countResult = sqlSelect1($countQuery, 'i', [$userId]);
        $total = $countResult['total'] ?? 0;
        
        // Get requests
        $requestsQuery = "SELECT id, title, author, genre, isbn, notes, reason, status, 
                                requested_at, updated_at, admin_notes
                         FROM book_requests 
                         WHERE user_id = ? 
                         ORDER BY requested_at DESC 
                         LIMIT ? OFFSET ?";
        
        $requests = sqlSelect($requestsQuery, 'iii', [$userId, $limit, $offset]);
        
        $response['success'] = true;
        $response['data'] = [
            'requests' => $requests,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ]
        ];
        
    } else {
        $response['message'] = 'Method not allowed';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Database error: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Book request API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);

/**
 * Class for attaching OpenAPI annotations
 */
class BookRequestAPI
{
    // Empty class to attach OpenAPI annotations
}
?>