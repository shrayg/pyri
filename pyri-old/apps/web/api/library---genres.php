<?php
include __DIR__ . '/../config/config.inc.php';
include __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/http-methods.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Only allow GET requests for retrieving genres (RESTful)
requireGetMethod();

$response = ['success' => false, 'message' => '', 'data' => []];

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get all genres with book counts
        $query = "SELECT g.id, g.name, COUNT(b.id) as count 
                  FROM genres g 
                  LEFT JOIN books b ON g.id = b.genre_id 
                  GROUP BY g.id, g.name 
                  ORDER BY g.name ASC";
        $genres = sqlSelect($query);
        
        // Convert id and count to integer
        foreach ($genres as &$genre) {
            $genre['id'] = (int)$genre['id'];
            $genre['count'] = (int)$genre['count'];
        }
        
        $response['success'] = true;
        $response['data'] = $genres;
    } else {
        $response['message'] = 'Method not allowed';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Error loading genres: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Genres API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>