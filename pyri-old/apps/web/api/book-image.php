<?php
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    $bookId = $_GET['book_id'] ?? '';
    $imageName = $_GET['image'] ?? '';
    
    if (empty($bookId) || empty($imageName)) {
        throw new Exception('Book ID and image name are required');
    }
    
    // Validate book access
    $accessQuery = "SELECT b.*, uba.access_type
                    FROM books b
                    LEFT JOIN user_book_access uba ON b.id = uba.book_id AND uba.user_id = ? AND uba.deleted_at IS NULL
                    WHERE b.id = ? AND (
                        (b.book_type = 'public_domain') OR
                        (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased'))
                    )
                    LIMIT 1";
    
    $bookResult = sqlSelect($accessQuery, 'iii', [$userId, $bookId, $userId]);
    
    if (empty($bookResult)) {
        throw new Exception('Book not found or access denied');
    }
    
    // Sanitize image name to prevent path traversal
    $imageName = basename($imageName);
    if (!preg_match('/^img-\d+\.(png|jpg|jpeg)$/', $imageName)) {
        throw new Exception('Invalid image name format');
    }
    
    // Construct image path
    $imagePath = BOOKS_BASE_DIR . "/parsed_content/book_{$bookId}/images/{$imageName}";
    
    if (!file_exists($imagePath)) {
        throw new Exception('Image not found');
    }
    
    // Get image info
    $imageInfo = getimagesize($imagePath);
    if ($imageInfo === false) {
        throw new Exception('Invalid image file');
    }
    
    // Set appropriate headers
    $mimeType = $imageInfo['mime'];
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . filesize($imagePath));
    header('Cache-Control: public, max-age=31536000'); // Cache for 1 year
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
    
    // Output the image
    readfile($imagePath);
    
} catch (Exception $e) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>