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
    $mediaType = $_GET['type'] ?? 'cover'; // cover, content, chapter
    $fileName = $_GET['file'] ?? '';
    
    if (empty($bookId)) {
        throw new Exception('Book ID is required');
    }
    
    // Validate book access
    $accessQuery = "SELECT b.id, b.title, b.cover_image, b.book_type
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
    
    $book = $bookResult[0];
    $mediaPath = null;
    $defaultPath = null;
    
    switch ($mediaType) {
        case 'cover':
            // Serve cover images
            if (!empty($book['cover_image'])) {
                $mediaPath = __DIR__ . '/../' . $book['cover_image'];
            }
            $defaultPath = __DIR__ . '/../s3/assets/images/default-book-cover.png';
            break;
            
        case 'content':
            // Serve EPUB content images (from extracted media)
            if (empty($fileName)) {
                throw new Exception('File name is required for content media');
            }
            
            // Sanitize filename to prevent path traversal
            $fileName = basename($fileName);
            if (!preg_match('/^[a-zA-Z0-9._-]+\.(png|jpg|jpeg|gif|svg|webp)$/i', $fileName)) {
                throw new Exception('Invalid file name format');
            }
            
            // Check multiple possible locations for the image
            $possiblePaths = [
                __DIR__ . "/../books/extracted_content/book_{$bookId}/media/{$fileName}",
                __DIR__ . "/../books/parsed_content/book_{$bookId}/media/{$fileName}",
                __DIR__ . "/../books/covers/{$fileName}",
            ];
            
            foreach ($possiblePaths as $path) {
                if (file_exists($path)) {
                    $mediaPath = $path;
                    break;
                }
            }
            break;
            
        default:
            throw new Exception('Invalid media type');
    }
    
    // Check if media file exists
    if (!$mediaPath || !file_exists($mediaPath)) {
        if ($defaultPath && file_exists($defaultPath)) {
            $mediaPath = $defaultPath;
        } else {
            throw new Exception('Media file not found');
        }
    }
    
    // Get image info and validate
    $imageInfo = @getimagesize($mediaPath);
    if ($imageInfo === false) {
        throw new Exception('Invalid media file');
    }
    
    // Set appropriate headers
    $mimeType = $imageInfo['mime'];
    $fileSize = filesize($mediaPath);
    $lastModified = filemtime($mediaPath);
    
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . $fileSize);
    header('Cache-Control: public, max-age=31536000'); // Cache for 1 year
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
    
    // Handle conditional requests for better caching
    $etag = md5($lastModified . $fileSize);
    header('ETag: "' . $etag . '"');
    
    $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
    $ifModifiedSince = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';
    
    if (($ifNoneMatch && $ifNoneMatch === '"' . $etag . '"') || 
        ($ifModifiedSince && strtotime($ifModifiedSince) >= $lastModified)) {
        http_response_code(304);
        exit;
    }
    
    // Output the media file
    readfile($mediaPath);
    
} catch (Exception $e) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    flog(LEVEL_WARNING, "Media serving error: " . $e->getMessage(), 'media');
}
?>