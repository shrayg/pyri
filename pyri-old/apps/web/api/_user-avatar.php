<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once('shared/http-methods.inc.php');

// Only allow GET requests
requireGetMethod();

try {
    // Get user ID from URL parameter or default to current user (1 for now)
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 1;
    
    if ($userId <= 0) {
        http_response_code(400);
        exit('Invalid user ID');
    }
    
    // Get user's avatar filename from database
    $user = sqlSelect1("SELECT avatar FROM users WHERE id = ?", 'i', [$userId]);
    
    if (!$user || !$user['avatar']) {
        http_response_code(404);
        exit('Avatar not found');
    }
    
    // Sanitize the filename (additional security)
    $avatarFilename = basename($user['avatar']);
    $filePath = '../uploads/avatars/' . $avatarFilename;
    
    // Check if file exists and is within the avatars directory
    if (!file_exists($filePath) || !is_file($filePath)) {
        http_response_code(404);
        exit('Avatar file not found');
    }
    
    // Verify the file is in the correct directory (security check)
    $realPath = realpath($filePath);
    $expectedDir = realpath('../uploads/avatars/');
    
    if (!$realPath || strpos($realPath, $expectedDir) !== 0) {
        http_response_code(403);
        exit('Access denied');
    }
    
    // Get file info
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $filePath);
    finfo_close($finfo);
    
    // Validate that it's an image
    if (!str_starts_with($mimeType, 'image/')) {
        http_response_code(400);
        exit('Invalid file type');
    }
    
    // Set appropriate headers
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . filesize($filePath));
    header('Cache-Control: public, max-age=31536000'); // Cache for 1 year
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');
    
    // Log the request
    flog(LEVEL_DEBUG, "Avatar served for user $userId: $avatarFilename", 'API');
    
    // Output the file
    readfile($filePath);
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'API Error in user-avatar: ' . $e->getMessage(), 'API');
    http_response_code(500);
    exit('Internal server error');
}
?>