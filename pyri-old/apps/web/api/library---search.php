<?php
// Include necessary files
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/http-methods.inc.php';
require_once __DIR__ . '/../components/BookContentParser.php';

// Set JSON response headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow GET requests for search (RESTful)
requireGetMethod();

try {
    // Initialize database connection
    $db = new PDO(
        "mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE . ";charset=utf8mb4",
        MYSQL_USERNAME,
        MYSQL_PASSWORD,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    
    // Get request parameters (GET only for search/read operations)
    $action = $_GET['action'] ?? 'search';
    $query = $_GET['q'] ?? '';
    $searchType = $_GET['search_type'] ?? 'mixed'; // content, notes, mixed
    $bookIds = $_GET['book_ids'] ?? null;
    
    // Pagination parameters
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(20, max(8, (int)($_GET['limit'] ?? 8)));
    $offset = ($page - 1) * $limit;
    
    // Filter parameters (same as library API)
    $typeFilter = $_GET['type'] ?? 'all';
    $typesFilter = $_GET['types'] ?? '';
    $genreFilter = $_GET['genre'] ?? '';
    $authorFilter = $_GET['author'] ?? '';
    $ratingFilter = $_GET['rating'] ?? '';
    $formatFilter = $_GET['format'] ?? '';
    
    // Sorting parameters
    $sortBy = $_GET['sort'] ?? 'upload_date';
    $sortDir = strtoupper($_GET['dir'] ?? 'DESC');
    
    // Handle multiple types and genres
    if (is_array($typesFilter)) {
        $typesFilter = array_filter($typesFilter);
    } else if (!empty($typesFilter)) {
        $typesFilter = array_filter(explode(',', $typesFilter));
    } else {
        $typesFilter = [];
    }
    
    if (is_array($genreFilter)) {
        $genreFilter = array_filter($genreFilter);
    } else if (!empty($genreFilter)) {
        $genreFilter = array_filter(explode(',', $genreFilter));
    } else {
        $genreFilter = [];
    }
    
    // Get authenticated user ID - requires valid authentication
    require_once __DIR__ . '/shared/jwt-auth.inc.php';
    $userId = JWTAuth::requireAuth();
    
    // Parse book IDs if provided
    if ($bookIds && is_string($bookIds)) {
        $bookIds = array_filter(array_map('intval', explode(',', $bookIds)));
    }
    
    // Validate required parameters
    if (empty($query) && $action === 'search') {
        http_response_code(400);
        echo json_encode(['error' => 'Search query is required']);
        exit();
    }
    
    // Initialize parser
    $parser = new BookContentParser($db);
    
    // Handle different actions
    switch ($action) {
        case 'search':
            handleSearch($parser, $db, $query, $searchType, $userId, $limit, $offset, $page, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir);
            break;
            
        case 'suggestions':
            handleSuggestions($db, $query, $userId, $limit);
            break;
            
        case 'recent':
            handleRecentSearches($db, $userId, $limit);
            break;
            
        default:
            http_response_code(400);
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()]);
}

/**
 * Process search query to extract significant keywords and prepare for search
 * Can be used for both fulltext search preparation and keyword extraction
 *
 * @param string $query The search query
 * @param string $mode 'keywords' for array of keywords, 'fulltext' for fulltext search string
 * @return mixed Array of keywords or string depending on mode
 */
function processSearchQuery($query, $mode = 'keywords') {
    // Remove punctuation but preserve apostrophes within words (like friedman's)
    // First, protect possessive apostrophes by replacing them temporarily
    $query = preg_replace("/(\w)'s/", "$1POSSESSIVE", $query);
    // Remove other punctuation
    $query = preg_replace('/[?!.,;:\'"()]/', '', $query);
    // Restore possessive apostrophes
    $query = str_replace("POSSESSIVE", "'s", $query);

    // Comprehensive list of stop words to ignore
    $stopWords = ['the', 'is', 'at', 'which', 'on', 'a', 'an', 'as', 'are', 'was', 'were',
                  'of', 'in', 'to', 'for', 'with', 'by', 'from', 'both', 'these', 'against',
                  'this', 'that', 'those', 'right', 'what', 'how', 'why', 'when', 'where',
                  'all', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will',
                  'would', 'could', 'should', 'may', 'might', 'must', 'can', 'could'];

    // Split into words
    $words = preg_split('/\s+/', strtolower($query), -1, PREG_SPLIT_NO_EMPTY);

    // Filter out stop words and keep only significant words (3+ characters)
    $keywords = [];
    foreach ($words as $word) {
        // Clean the word but preserve apostrophes for possessives
        $cleanWord = trim($word, '.,!?;:"`');

        // For fulltext mode, keep possessives intact as MySQL handles them
        // For keywords mode, remove possessive suffix
        if ($mode === 'keywords') {
            // Check if it's a possessive (e.g., "friedman's") and extract the base word
            if (substr($cleanWord, -2) === "'s" || substr($cleanWord, -2) === "'s") {
                $cleanWord = substr($cleanWord, 0, -2);
            }
        }

        // Keep if significant
        if (strlen($cleanWord) >= 3 && !in_array(str_replace("'s", "", strtolower($cleanWord)), $stopWords)) {
            $keywords[] = $cleanWord;
        }
    }

    // Remove duplicates
    $keywords = array_unique($keywords);

    // Return based on mode
    if ($mode === 'keywords') {
        return $keywords;
    } else if ($mode === 'fulltext') {
        // For fulltext search, create phrase and required word search
        if (count($keywords) > 1) {
            $phraseSearch = '"' . implode(' ', $keywords) . '"';
            $requiredWords = '+' . implode(' +', $keywords);
            return $phraseSearch . ' ' . $requiredWords;
        } else if (count($keywords) == 1) {
            return '+' . $keywords[0];
        }
        return $query; // Fallback to original if no valid words
    }

    return $keywords; // Default to keywords
}

/**
 * Search book metadata (title/author)
 */
function searchBookMetadata($db, $query, $userId) {
    try {
        $searchStart = microtime(true);

        // Extract significant keywords from the query
        $keywords = processSearchQuery($query, 'keywords');

        if (empty($keywords)) {
            return ['success' => true, 'results' => [], 'count' => 0, 'search_time_ms' => 0];
        }

        // Build WHERE conditions for each keyword
        $whereConditions = [];
        $params = [];

        foreach ($keywords as $keyword) {
            $searchPattern = '%' . $keyword . '%';
            $whereConditions[] = "(LOWER(b.title) LIKE LOWER(?) OR LOWER(b.author) LIKE LOWER(?))";
            $params[] = $searchPattern;
            $params[] = $searchPattern;
        }

        // Add user access parameters
        $params[] = $userId;
        $params[] = $userId;

        // Search in title and author fields
        $sql = "
            SELECT DISTINCT b.id as book_id, b.title, b.author,
                   100 as relevance
            FROM books b
            LEFT JOIN user_book_access uba ON b.id = uba.book_id
            WHERE (" . implode(' AND ', $whereConditions) . ")
            AND (
                (b.book_type = 'public_domain') OR
                (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL) OR
                (b.uploaded_by = ?)
            )
            ORDER BY relevance DESC
            LIMIT 100
        ";
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $searchTime = (microtime(true) - $searchStart) * 1000;
        
        return [
            'success' => true,
            'results' => $results,
            'count' => count($results),
            'search_time_ms' => round($searchTime, 2)
        ];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Metadata search error: ' . $e->getMessage()];
    }
}

/**
 * Handle search request with integrated filtering and pagination
 */
function handleSearch($parser, $db, $query, $searchType, $userId, $limit, $offset, $page, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir) {
    $searchStart = microtime(true);
    
    try {
        // If no search query, fallback to regular library API behavior
        if (empty($query)) {
            return handleLibraryList($db, $userId, $page, $limit, $offset, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir);
        }
        
        // Get book IDs that match search criteria
        $searchBookIds = [];
        $searchNoteIds = [];
        
        // Search book metadata (title/author)
        if ($searchType === 'metadata' || $searchType === 'mixed') {
            $metadataResults = searchBookMetadata($db, $query, $userId);
            if ($metadataResults['success']) {
                foreach ($metadataResults['results'] as $result) {
                    $searchBookIds[] = $result['book_id'];
                }
            }
        }
        
        // Search book content
        if ($searchType === 'content' || $searchType === 'mixed') {
            // For mixed search with specific queries, use stricter content matching
            $processedQuery = processSearchQuery($query, 'fulltext');
            $contentResults = $parser->searchContent($processedQuery, $userId, null);
            if ($contentResults['success']) {
                foreach ($contentResults['results'] as $result) {
                    // Only include content results with significant relevance
                    // This helps filter out weak matches when we have strong note matches
                    // Higher threshold for more specific queries
                    if (!isset($result['content_relevance']) || $result['content_relevance'] > 5.0) {
                        $searchBookIds[] = $result['book_id'];
                    }
                }
            }
        }
        
        // Search user notes
        if ($searchType === 'notes' || $searchType === 'mixed') {
            $notesResults = searchUserNotes($db, $query, $userId, null, 1000); // Get all matching notes
            if ($notesResults['success']) {
                foreach ($notesResults['results'] as $result) {
                    $searchBookIds[] = $result['book_id'];
                    $searchNoteIds[] = $result['id'];
                }
            }
        }
        
        // Remove duplicate book IDs
        $searchBookIds = array_unique($searchBookIds);
        
        // If no books found in search, return empty results
        if (empty($searchBookIds)) {
            echo json_encode([
                'success' => true,
                'query' => $query,
                'search_type' => $searchType,
                'book_ids' => [],
                'note_ids' => [],
                'total_results' => 0,
                'search_time_ms' => round((microtime(true) - $searchStart) * 1000, 2),
                'pagination' => [
                    'current_page' => $page,
                    'per_page' => $limit,
                    'total' => 0,
                    'total_pages' => 0
                ]
            ]);
            return;
        }
        
        // Apply library filters to search results
        $filteredBookIds = applyLibraryFilters($db, $searchBookIds, $userId, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir);
        
        // Get total count for pagination
        $total = count($filteredBookIds);
        
        // Apply pagination
        $paginatedBookIds = array_slice($filteredBookIds, $offset, $limit);
        
        $searchTime = (microtime(true) - $searchStart) * 1000;
        
        // Log search
        logSearch($db, $userId, $query, $searchType, $total, $searchTime);
        
        echo json_encode([
            'success' => true,
            'query' => $query,
            'search_type' => $searchType,
            'book_ids' => array_values($paginatedBookIds),
            'note_ids' => array_values($searchNoteIds),
            'total_results' => $total,
            'search_time_ms' => round($searchTime, 2),
            'pagination' => [
                'current_page' => $page,
                'per_page' => $limit,
                'total' => $total,
                'total_pages' => ceil($total / $limit)
            ],
            'filters' => [
                'type' => $typeFilter,
                'types' => $typesFilter,
                'genre' => $genreFilter,
                'author' => $authorFilter,
                'rating' => $ratingFilter,
                'format' => $formatFilter,
                'search' => $query
            ],
            'sorting' => [
                'column' => $sortBy,
                'direction' => $sortDir
            ]
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Search failed: ' . $e->getMessage()]);
    }
}


/**
 * Search user notes
 */
function searchUserNotes($db, $query, $userId, $bookIds, $limit) {
    try {
        // Process query for more strict fulltext search
        $processedQuery = processSearchQuery($query, 'fulltext');

        $sql = "
            SELECT un.*, h.selected_text, h.highlight_color, h.character_start, h.character_end,
                   b.title as book_title, b.author as book_author
            FROM user_notes un
            LEFT JOIN highlights h ON un.highlight_id = h.id
            JOIN books b ON un.book_id = b.id
            WHERE un.user_id = ?
            AND (MATCH(h.selected_text) AGAINST(? IN BOOLEAN MODE)
                 OR MATCH(un.note_text) AGAINST(? IN BOOLEAN MODE))
        ";

        $params = [$userId, $processedQuery, $processedQuery];
        
        // Add book restrictions if specified
        if ($bookIds && is_array($bookIds)) {
            $placeholders = str_repeat('?,', count($bookIds) - 1) . '?';
            $sql .= " AND un.book_id IN ($placeholders)";
            $params = array_merge($params, $bookIds);
        }
        
        $sql .= " ORDER BY un.created_at DESC LIMIT ?";
        $params[] = $limit;
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll();
        
        return ['success' => true, 'results' => $results];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Notes search error: ' . $e->getMessage()];
    }
}

/**
 * Combine search results from different sources
 */
function combineSearchResults($results, $limit) {
    $combined = [];
    
    // Add content results
    if (isset($results['content'])) {
        foreach ($results['content'] as $result) {
            $combined[] = [
                'type' => 'content',
                'id' => $result['id'],
                'book_id' => $result['book_id'],
                'book_title' => $result['title'],
                'book_author' => $result['author'],
                'book_format' => $result['format'],
                'content_type' => $result['content_type'],
                'chapter_number' => $result['chapter_number'],
                'page_number' => $result['page_number'],
                'content' => substr($result['content_text'], 0, 500) . '...',
                'word_count' => $result['word_count'],
                'relevance' => 'high' // TODO: Calculate relevance score
            ];
        }
    }
    
    // Add notes results
    if (isset($results['notes'])) {
        foreach ($results['notes'] as $result) {
            $combined[] = [
                'type' => 'note',
                'id' => $result['id'],
                'book_id' => $result['book_id'],
                'book_title' => $result['book_title'],
                'book_author' => $result['book_author'],
                'note_type' => $result['note_type'],
                'highlight_color' => $result['highlight_color'],
                'chapter_number' => $result['chapter_number'],
                'page_number' => $result['page_number'],
                'selected_text' => $result['selected_text'],
                'note_text' => $result['note_text'],
                'created_at' => $result['created_at'],
                'relevance' => 'medium' // TODO: Calculate relevance score
            ];
        }
    }
    
    // Sort by relevance and limit
    usort($combined, function($a, $b) {
        $relevanceOrder = ['high' => 3, 'medium' => 2, 'low' => 1];
        return $relevanceOrder[$b['relevance']] - $relevanceOrder[$a['relevance']];
    });
    
    return array_slice($combined, 0, $limit);
}

/**
 * Handle search suggestions
 */
function handleSuggestions($db, $query, $userId, $limit) {
    try {
        $suggestions = [];
        
        // Get recent searches
        $stmt = $db->prepare("
            SELECT search_query, MAX(searched_at) as last_searched
            FROM search_history 
            WHERE user_id = ? AND search_query LIKE ? 
            GROUP BY search_query
            ORDER BY last_searched DESC 
            LIMIT ?
        ");
        $stmt->execute([$userId, "%$query%", $limit]);
        $recentSearches = $stmt->fetchAll();
        
        foreach ($recentSearches as $search) {
            $suggestions[] = [
                'type' => 'recent',
                'text' => $search['search_query'],
                'category' => 'Recent Searches'
            ];
        }
        
        // Get book titles and authors
        $stmt = $db->prepare("
            SELECT DISTINCT title as text, 'book_title' as type
            FROM books 
            WHERE title LIKE ? 
            UNION 
            SELECT DISTINCT author as text, 'book_author' as type
            FROM books 
            WHERE author LIKE ?
            LIMIT ?
        ");
        $stmt->execute(["%$query%", "%$query%", $limit]);
        $bookSuggestions = $stmt->fetchAll();
        
        foreach ($bookSuggestions as $suggestion) {
            $suggestions[] = [
                'type' => $suggestion['type'],
                'text' => $suggestion['text'],
                'category' => $suggestion['type'] === 'book_title' ? 'Book Titles' : 'Authors'
            ];
        }
        
        echo json_encode([
            'success' => true,
            'suggestions' => array_slice($suggestions, 0, $limit)
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Suggestions failed: ' . $e->getMessage()]);
    }
}

/**
 * Handle recent searches
 */
function handleRecentSearches($db, $userId, $limit) {
    try {
        $stmt = $db->prepare("
            SELECT search_query, search_type, results_count, searched_at
            FROM search_history 
            WHERE user_id = ? 
            ORDER BY searched_at DESC 
            LIMIT ?
        ");
        $stmt->execute([$userId, $limit]);
        $searches = $stmt->fetchAll();
        
        echo json_encode([
            'success' => true,
            'recent_searches' => $searches
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Recent searches failed: ' . $e->getMessage()]);
    }
}

/**
 * Apply library filters to search results
 */
function applyLibraryFilters($db, $bookIds, $userId, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir) {
    if (empty($bookIds)) {
        return [];
    }
    
    // Build filter query
    $placeholders = str_repeat('?,', count($bookIds) - 1) . '?';
    $baseQuery = "SELECT DISTINCT b.id, b.upload_date, b.title, b.author, b.rating, urp.last_read_at
                  FROM books b 
                  LEFT JOIN user_book_access uba ON b.id = uba.book_id
                  LEFT JOIN genres g ON b.genre_id = g.id
                  LEFT JOIN user_reading_progress urp ON b.id = urp.book_id AND urp.user_id = ?
                  WHERE b.id IN ($placeholders)
                  AND (
                      (b.book_type = 'public_domain') OR
                      (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL) OR
                      (b.uploaded_by = ?)
                  )";
    
    $params = [$userId];
    $params = array_merge($params, $bookIds);
    $params[] = $userId;
    $params[] = $userId;
    
    // Apply type filters
    if (!empty($typesFilter)) {
        $typeConditions = [];
        foreach ($typesFilter as $type) {
            switch ($type) {
                case 'book':
                    $typeConditions[] = "b.category = 'book'";
                    break;
                case 'article':
                    $typeConditions[] = "b.category = 'article'";
                    break;
                case 'pdf':
                    $typeConditions[] = "b.category = 'pdf'";
                    break;
            }
        }
        if (!empty($typeConditions)) {
            $baseQuery .= " AND (" . implode(' OR ', $typeConditions) . ")";
        }
    } else if ($typeFilter !== 'all') {
        switch ($typeFilter) {
            case 'books':
                $baseQuery .= " AND b.category = 'book'";
                break;
            case 'articles':
                $baseQuery .= " AND b.category = 'article'";
                break;
            case 'pdf':
                $baseQuery .= " AND b.category = 'pdf'";
                break;
        }
    }
    
    // Apply genre filter
    if (!empty($genreFilter)) {
        $genrePlaceholders = str_repeat('?,', count($genreFilter) - 1) . '?';
        $baseQuery .= " AND g.name IN ($genrePlaceholders)";
        $params = array_merge($params, $genreFilter);
    }
    
    // Apply author filter
    if (!empty($authorFilter)) {
        $baseQuery .= " AND b.author LIKE ?";
        $params[] = '%' . $authorFilter . '%';
    }
    
    // Apply rating filter
    if (!empty($ratingFilter)) {
        $baseQuery .= " AND b.rating >= ?";
        $params[] = (float)$ratingFilter;
    }
    
    // Apply format filter
    if (!empty($formatFilter)) {
        $baseQuery .= " AND b.format = ?";
        $params[] = $formatFilter;
    }
    
    // Apply sorting
    $sortColumns = [
        'title' => 'b.title',
        'author' => 'b.author',
        'upload_date' => 'b.upload_date',
        'rating' => 'b.rating',
        'last_read' => 'urp.last_read_at'
    ];
    
    $sortColumn = $sortColumns[$sortBy] ?? 'b.upload_date';
    $sortDirection = in_array($sortDir, ['ASC', 'DESC']) ? $sortDir : 'DESC';
    
    $baseQuery .= " ORDER BY $sortColumn $sortDirection";
    
    try {
        $stmt = $db->prepare($baseQuery);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return array_column($results, 'id');
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error applying library filters: " . $e->getMessage());
        return $bookIds; // Return original book IDs if filtering fails
    }
}

/**
 * Handle library list when no search query (fallback to regular library API)
 */
function handleLibraryList($db, $userId, $page, $limit, $offset, $typeFilter, $typesFilter, $genreFilter, $authorFilter, $ratingFilter, $formatFilter, $sortBy, $sortDir) {
    // This mirrors the library API list action
    $baseQuery = "FROM books b 
                 LEFT JOIN user_book_access uba ON b.id = uba.book_id
                 LEFT JOIN genres g ON b.genre_id = g.id
                 LEFT JOIN user_reading_progress urp ON b.id = urp.book_id AND urp.user_id = ?
                 WHERE (
                     (b.book_type = 'public_domain') OR
                     (uba.user_id = ? AND uba.access_type IN ('owner', 'purchased') AND uba.deleted_at IS NULL) OR
                     (b.uploaded_by = ?)
                 )";
    
    $params = [$userId, $userId, $userId];
    $types = 'iii';
    
    // Apply filters (same logic as library API)
    if (!empty($typesFilter)) {
        $typeConditions = [];
        foreach ($typesFilter as $type) {
            switch ($type) {
                case 'book':
                    $typeConditions[] = "b.category = 'book'";
                    break;
                case 'article':
                    $typeConditions[] = "b.category = 'article'";
                    break;
                case 'pdf':
                    $typeConditions[] = "b.category = 'pdf'";
                    break;
            }
        }
        if (!empty($typeConditions)) {
            $baseQuery .= " AND (" . implode(' OR ', $typeConditions) . ")";
        }
    } else if ($typeFilter !== 'all') {
        switch ($typeFilter) {
            case 'books':
                $baseQuery .= " AND b.category = 'book'";
                break;
            case 'articles':
                $baseQuery .= " AND b.category = 'article'";
                break;
            case 'pdf':
                $baseQuery .= " AND b.category = 'pdf'";
                break;
        }
    }
    
    if (!empty($genreFilter)) {
        $placeholders = str_repeat('?,', count($genreFilter) - 1) . '?';
        $baseQuery .= " AND g.name IN ($placeholders)";
        foreach ($genreFilter as $genre) {
            $params[] = $genre;
            $types .= 's';
        }
    }
    
    if (!empty($authorFilter)) {
        $baseQuery .= " AND b.author LIKE ?";
        $params[] = '%' . $authorFilter . '%';
        $types .= 's';
    }
    
    if (!empty($ratingFilter)) {
        $baseQuery .= " AND b.rating >= ?";
        $params[] = (float)$ratingFilter;
        $types .= 'd';
    }
    
    if (!empty($formatFilter)) {
        $baseQuery .= " AND b.format = ?";
        $params[] = $formatFilter;
        $types .= 's';
    }
    
    // Get total count
    $countQuery = "SELECT COUNT(DISTINCT b.id) as total " . $baseQuery;
    $stmt = $db->prepare($countQuery);
    $stmt->execute($params);
    $countResult = $stmt->fetch(PDO::FETCH_ASSOC);
    $total = $countResult['total'] ?? 0;
    
    // Apply sorting
    $sortColumns = [
        'title' => 'b.title',
        'author' => 'b.author',
        'upload_date' => 'b.upload_date',
        'rating' => 'b.rating',
        'last_read' => 'urp.last_read_at'
    ];
    
    $sortColumn = $sortColumns[$sortBy] ?? 'b.upload_date';
    $sortDirection = in_array($sortDir, ['ASC', 'DESC']) ? $sortDir : 'DESC';
    
    // Get book IDs with pagination
    $listQuery = "SELECT DISTINCT b.id, $sortColumn " . $baseQuery . " 
                 ORDER BY $sortColumn $sortDirection 
                 LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $stmt = $db->prepare($listQuery);
    $stmt->execute($params);
    $books = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $bookIds = array_column($books, 'id');
    
    echo json_encode([
        'success' => true,
        'query' => '',
        'search_type' => 'mixed',
        'book_ids' => $bookIds,
        'note_ids' => [],
        'total_results' => $total,
        'search_time_ms' => 0,
        'pagination' => [
            'current_page' => $page,
            'per_page' => $limit,
            'total' => $total,
            'total_pages' => ceil($total / $limit)
        ],
        'filters' => [
            'type' => $typeFilter,
            'types' => $typesFilter,
            'genre' => $genreFilter,
            'author' => $authorFilter,
            'rating' => $ratingFilter,
            'format' => $formatFilter,
            'search' => ''
        ],
        'sorting' => [
            'column' => $sortBy,
            'direction' => $sortDir
        ]
    ]);
}

/**
 * Log search query
 */
function logSearch($db, $userId, $query, $type, $resultCount, $searchTime) {
    try {
        $stmt = $db->prepare("
            INSERT INTO search_history (user_id, search_query, search_type, results_count, search_time_ms, ip_address)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$userId, $query, $type, $resultCount, $searchTime, $_SERVER['REMOTE_ADDR'] ?? null]);
    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Error logging search: " . $e->getMessage());
    }
}
?>