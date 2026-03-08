<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once './shared/db.inc.php';
require_once './shared/jwt-auth.inc.php';

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    exit(0);
}

$user_id = JWTAuth::requireAuth();

try {
    handleSearch($user_id);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error', 'message' => $e->getMessage()]);
}

function handleSearch($user_id) {
    global $conn;
    
    $query = trim($_GET['query'] ?? '');
    $status = $_GET['status'] ?? 'all';
    $category = $_GET['category'] ?? null;
    $search_in = $_GET['search_in'] ?? 'all'; // 'title', 'content', 'description', 'all'
    $sort_by = $_GET['sort_by'] ?? 'relevance';
    $sort_order = $_GET['sort_order'] ?? 'DESC';
    $limit = min(100, max(1, intval($_GET['limit'] ?? 20)));
    $offset = max(0, intval($_GET['offset'] ?? 0));
    
    if (empty($query)) {
        http_response_code(400);
        echo json_encode(['error' => 'Search query is required']);
        return;
    }
    
    // Build search conditions based on search_in parameter
    $search_conditions = [];
    $search_params = [];
    
    switch ($search_in) {
        case 'title':
            $search_conditions[] = 'wp.title LIKE ?';
            $search_params[] = '%' . $query . '%';
            break;
        case 'content':
            $search_conditions[] = 'wp.content LIKE ?';
            $search_params[] = '%' . $query . '%';
            break;
        case 'description':
            $search_conditions[] = 'wp.description LIKE ?';
            $search_params[] = '%' . $query . '%';
            break;
        default: // 'all'
            $search_conditions[] = 'wp.title LIKE ?';
            $search_conditions[] = 'wp.description LIKE ?';
            $search_conditions[] = 'wp.content LIKE ?';
            $search_param = '%' . $query . '%';
            $search_params[] = $search_param;
            $search_params[] = $search_param;
            $search_params[] = $search_param;
            break;
    }
    
    $where_clause = 'WHERE wp.user_id = ? AND (' . implode(' OR ', $search_conditions) . ')';
    $params = [$user_id, ...$search_params];
    
    // Add additional filters
    if ($status !== 'all') {
        $where_clause .= ' AND wp.status = ?';
        $params[] = $status;
    }
    
    if ($category) {
        $where_clause .= ' AND wp.category = ?';
        $params[] = $category;
    }
    
    // Build ORDER BY clause
    $order_clause = 'ORDER BY ';
    switch ($sort_by) {
        case 'title':
            $order_clause .= "wp.title $sort_order";
            break;
        case 'created_at':
            $order_clause .= "wp.created_at $sort_order";
            break;
        case 'updated_at':
            $order_clause .= "wp.updated_at $sort_order";
            break;
        case 'word_count':
            $order_clause .= "wp.word_count $sort_order";
            break;
        case 'status':
            $order_clause .= "wp.status $sort_order";
            break;
        case 'relevance':
        default:
            // Calculate relevance score based on where matches occur
            $relevance_case = "CASE 
                WHEN wp.title LIKE ? THEN 3
                WHEN wp.description LIKE ? THEN 2
                WHEN wp.content LIKE ? THEN 1
                ELSE 0
            END";
            $order_clause = "ORDER BY $relevance_case DESC, wp.updated_at DESC";
            // Add relevance parameters
            $relevance_params = ['%' . $query . '%', '%' . $query . '%', '%' . $query . '%'];
            break;
    }
    
    // Build the main query
    $sql = "SELECT wp.*, wc.category_name,
                   COUNT(wps.id) as section_count,
                   COUNT(wpa.id) as annotation_count";
    
    // Add relevance score if sorting by relevance
    if ($sort_by === 'relevance') {
        $sql .= ", $relevance_case as relevance_score";
    }
    
    $sql .= " FROM writing_projects wp
            LEFT JOIN writing_categories wc ON wp.category = wc.category_name
            LEFT JOIN writing_project_sections wps ON wp.id = wps.project_id
            LEFT JOIN writing_project_annotations wpa ON wp.id = wpa.project_id
            $where_clause
            GROUP BY wp.id
            $order_clause
            LIMIT ? OFFSET ?";
    
    // Combine all parameters
    $final_params = $params;
    if ($sort_by === 'relevance') {
        $final_params = array_merge($params, $relevance_params);
    }
    $final_params[] = $limit;
    $final_params[] = $offset;
    
    $stmt = $conn->prepare($sql);
    $stmt->execute($final_params);
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get total count for pagination
    $count_sql = "SELECT COUNT(DISTINCT wp.id) as total
                  FROM writing_projects wp
                  LEFT JOIN writing_categories wc ON wp.category = wc.category_name
                  $where_clause";
    
    $count_stmt = $conn->prepare($count_sql);
    $count_stmt->execute($params);
    $total_count = $count_stmt->fetchColumn();
    
    // Add search highlights to results
    $highlighted_results = addSearchHighlights($projects, $query, $search_in);
    
    echo json_encode([
        'success' => true,
        'data' => $highlighted_results,
        'search_info' => [
            'query' => $query,
            'search_in' => $search_in,
            'status_filter' => $status,
            'category_filter' => $category,
            'sort_by' => $sort_by,
            'sort_order' => $sort_order
        ],
        'pagination' => [
            'total' => $total_count,
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + $limit) < $total_count
        ]
    ]);
}

function addSearchHighlights($projects, $query, $search_in) {
    $highlighted = [];
    
    foreach ($projects as $project) {
        $highlighted_project = $project;
        
        // Add highlights based on search_in parameter
        if ($search_in === 'all' || $search_in === 'title') {
            $highlighted_project['title_highlighted'] = highlightSearchTerm($project['title'], $query);
        }
        
        if ($search_in === 'all' || $search_in === 'description') {
            $highlighted_project['description_highlighted'] = highlightSearchTerm($project['description'], $query);
        }
        
        if ($search_in === 'all' || $search_in === 'content') {
            // For content, show a snippet with highlights
            $highlighted_project['content_snippet'] = getContentSnippet($project['content'], $query);
        }
        
        // Add match information
        $highlighted_project['match_info'] = getMatchInfo($project, $query);
        
        $highlighted[] = $highlighted_project;
    }
    
    return $highlighted;
}

function highlightSearchTerm($text, $query) {
    if (empty($text) || empty($query)) {
        return $text;
    }
    
    // Simple highlighting - in production, you might want more sophisticated highlighting
    $highlighted = preg_replace('/(' . preg_quote($query, '/') . ')/i', '<mark>$1</mark>', $text);
    return $highlighted;
}

function getContentSnippet($content, $query, $snippet_length = 200) {
    if (empty($content) || empty($query)) {
        return substr(strip_tags($content), 0, $snippet_length) . '...';
    }
    
    $clean_content = strip_tags($content);
    $query_pos = stripos($clean_content, $query);
    
    if ($query_pos === false) {
        return substr($clean_content, 0, $snippet_length) . '...';
    }
    
    // Extract snippet around the query
    $start = max(0, $query_pos - $snippet_length / 2);
    $snippet = substr($clean_content, $start, $snippet_length);
    
    // Add ellipsis if needed
    if ($start > 0) {
        $snippet = '...' . $snippet;
    }
    if (strlen($clean_content) > $start + $snippet_length) {
        $snippet .= '...';
    }
    
    // Highlight the query in the snippet
    return highlightSearchTerm($snippet, $query);
}

function getMatchInfo($project, $query) {
    $matches = [];
    
    if (stripos($project['title'], $query) !== false) {
        $matches[] = 'title';
    }
    
    if (stripos($project['description'], $query) !== false) {
        $matches[] = 'description';
    }
    
    if (stripos($project['content'], $query) !== false) {
        $matches[] = 'content';
    }
    
    return [
        'fields' => $matches,
        'total_matches' => count($matches)
    ];
}

?>