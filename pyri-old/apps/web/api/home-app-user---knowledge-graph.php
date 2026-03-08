<?php
require_once('../config/config.inc.php');
require_once('shared/db.inc.php');
require_once __DIR__ . '/shared/jwt-auth.inc.php';

// Set JSON header
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

try {
    // Get authenticated user ID - requires valid authentication
    $userId = JWTAuth::requireAuth();
    
    // Get user's books with reading stats
    // Note: knowledge_connections table removed - connections now handled by Persona microservice
    $books = sqlSelect("
        SELECT
            b.id,
            b.title,
            b.author,
            COALESCE(urp.progress_percentage, 0) as progress,
            COUNT(DISTINCT h.id) as highlights,
            COUNT(DISTINCT n.id) as notes,
            0 as connections,
            COALESCE(urp.updated_at, uba.created_at) as last_updated
        FROM user_book_access uba
        JOIN books b ON uba.book_id = b.id
        LEFT JOIN user_reading_progress urp ON urp.user_id = uba.user_id AND urp.book_id = b.id
        LEFT JOIN user_notes h ON h.user_id = ? AND h.book_id = b.id AND h.note_type = 'highlight'
        LEFT JOIN user_notes n ON n.user_id = ? AND n.book_id = b.id AND n.note_type = 'note'
        WHERE uba.user_id = ? AND uba.deleted_at IS NULL
        GROUP BY b.id, b.title, b.author, urp.progress_percentage, urp.updated_at, uba.created_at
        ORDER BY last_updated DESC
        LIMIT 10
    ", 'iii', [$userId, $userId, $userId]);
    
    // Get total reading statistics
    // Note: connections now handled by Persona microservice
    $totalStats = sqlSelect1("
        SELECT
            COUNT(DISTINCT uba.book_id) as total_books,
            COUNT(DISTINCT h.id) as total_highlights,
            COUNT(DISTINCT n.id) as total_notes,
            0 as total_connections
        FROM user_book_access uba
        LEFT JOIN user_notes h ON h.user_id = ? AND h.note_type = 'highlight'
        LEFT JOIN user_notes n ON n.user_id = ? AND n.note_type = 'note'
        WHERE uba.user_id = ? AND uba.deleted_at IS NULL
    ", 'iii', [$userId, $userId, $userId]);
    
    // Top concepts are now handled by Persona microservice
    // This endpoint returns empty array; frontend fetches from knowledge-graph---query.php
    $topConcepts = [];
    
    // Format books data
    $formattedBooks = array();
    foreach ($books as $book) {
        $formattedBooks[] = array(
            'id' => (int)$book['id'],
            'title' => $book['title'],
            'author' => $book['author'],
            'graphImage' => '/s3/assets/images/20250514-NH-Graph-photo.png', // Placeholder image
            'progress' => (int)$book['progress'],
            'highlights' => (int)$book['highlights'],
            'connections' => (int)$book['connections'],
            'concepts' => array() // Could be populated from book-specific concepts
        );
    }
    
    $graphData = array(
        'books' => $formattedBooks,
        'totalNodes' => (int)($totalStats['total_books'] ?? 0),
        'totalConnections' => (int)($totalStats['total_connections'] ?? 0),
        'totalConcepts' => count($topConcepts),
        'graphStats' => array(
            'totalBooks' => (int)($totalStats['total_books'] ?? 0),
            'totalHighlights' => (int)($totalStats['total_highlights'] ?? 0),
            'totalNotes' => (int)($totalStats['total_notes'] ?? 0),
            'totalConnections' => (int)($totalStats['total_connections'] ?? 0),
            'centralConcepts' => array_slice(array_column($topConcepts, 'concept_name'), 0, 5)
        )
    );

    // Log the API request
    if (defined('DEBUG') && DEBUG) {
        flog(LEVEL_DEBUG, 'API Request: /api/knowledge-graph - ' . json_encode($_GET), 'API');
    }

    http_response_code(200);
    echo json_encode($graphData);

} catch (Exception $e) {
    // Log error
    flog(LEVEL_ERROR, 'API Error in knowledge-graph: ' . $e->getMessage(), 'API');
    
    http_response_code(500);
    echo json_encode(array(
        'error' => 'Internal server error',
        'message' => 'Could not load knowledge graph'
    ));
}
?>