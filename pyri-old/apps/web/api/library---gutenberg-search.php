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

/**
 * Optimized function to make HTTP requests with retry logic
 */
function makeGutenbergRequest($url, $maxRetries = 3, $timeout = 30) {
    $retryDelay = 1; // Start with 1 second delay
    
    for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
        // Use cURL for better control and reliability
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_USERAGENT => 'Pyri Library System/1.0 (Contact: admin@example.com)',
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Accept-Encoding: gzip, deflate',
                'Connection: keep-alive'
            ],
            CURLOPT_ENCODING => '', // Enable automatic decompression
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            // Optimize for faster connections
            CURLOPT_TCP_NODELAY => true,
            CURLOPT_TCP_KEEPALIVE => 1,
            CURLOPT_TCP_KEEPIDLE => 30,
            CURLOPT_TCP_KEEPINTVL => 10
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        $totalTime = curl_getinfo($ch, CURLINFO_TOTAL_TIME);
        
        curl_close($ch);
        
        // Log performance metrics
        flog(LEVEL_INFO, "Gutenberg API request attempt $attempt: HTTP $httpCode, Time: {$totalTime}s, URL length: " . strlen($url), 'GUTENBERG_PERF');
        
        if ($response !== false && $httpCode === 200) {
            return $response;
        }
        
        // Log the error for debugging
        $errorMsg = $error ?: "HTTP $httpCode";
        flog(LEVEL_WARNING, "Gutenberg API attempt $attempt failed: $errorMsg", 'GUTENBERG_API');
        
        // Don't retry on client errors (4xx) - these won't improve with retries
        if ($httpCode >= 400 && $httpCode < 500) {
            break;
        }
        
        // Wait before retrying (exponential backoff)
        if ($attempt < $maxRetries) {
            sleep($retryDelay);
            $retryDelay *= 2; // Exponential backoff: 1s, 2s, 4s
        }
    }
    
    return false;
}

$response = ['success' => false, 'message' => '', 'results' => []];

// Get authenticated user ID - requires valid authentication
require_once __DIR__ . '/shared/jwt-auth.inc.php';
$userId = JWTAuth::requireAuth();

try {
    $method = $_SERVER['REQUEST_METHOD'];
    
    if ($method === 'GET') {
        // Get search parameters
        $title = $_GET['title'] ?? '';
        $author = $_GET['author'] ?? '';
        $subject = $_GET['subject'] ?? '';
        $subjects = $_GET['subject'] ?? []; // Handle multiple subjects
        $language = $_GET['language'] ?? 'en';
        
        // Handle both single subject and multiple subjects for backward compatibility
        if (!is_array($subjects)) {
            $subjects = !empty($subjects) ? [$subjects] : [];
        }
        
        // Build Gutenberg API search URL (using local service if available)
        $baseUrl = rtrim(GUTENDEX_API_URL, '/') . '/';
        $queryParts = [];
        
        if (!empty($title)) {
            $queryParts[] = 'search=' . urlencode($title);
        }
        
        if (!empty($author)) {
            $searchTerm = isset($title) && !empty($title) ? $title . ' ' . $author : $author;
            // Remove previous search and add combined search
            $queryParts = array_filter($queryParts, function($part) { return strpos($part, 'search=') !== 0; });
            $queryParts[] = 'search=' . urlencode($searchTerm);
        }
        
        // Handle multiple subjects - add each as separate topic parameter
        foreach ($subjects as $subjectItem) {
            if (!empty($subjectItem) && $subjectItem !== 'all') {
                $queryParts[] = 'topic=' . urlencode($subjectItem);
            }
        }
        
        // Handle language filtering
        if (!empty($language) && $language !== 'all') {
            // When searching only by author with default English, search all languages
            if (!empty($author) && empty($title) && $language === 'en' && !isset($_GET['language'])) {
                // Author-only search with default language - search all languages
                // Don't set language parameter to search across all languages
            } else {
                $queryParts[] = 'languages=' . urlencode($language);
            }
        }
        
        // Set page size - smaller for faster response
        $pageSize = min((int)($_GET['page_size'] ?? 20), 32); // Gutendx max is 32
        $queryParts[] = 'page_size=' . $pageSize;
        
        $url = $baseUrl . '?' . implode('&', $queryParts);
        
        // Check URL length - if too long, simplify the search
        if (strlen($url) > 2000) {
            flog(LEVEL_WARNING, 'Gutenberg search URL too long (' . strlen($url) . ' chars), simplifying search', 'GUTENBERG_API');
            
            // Fallback: use only the most basic search parameters
            $fallbackParts = [];
            if (!empty($title) || !empty($author)) {
                $searchTerm = trim(($title . ' ' . $author));
                $searchTerm = substr($searchTerm, 0, 50); // Limit to 50 characters
                $fallbackParts[] = 'search=' . urlencode($searchTerm);
            } elseif (!empty($subjects)) {
                $fallbackParts[] = 'topic=' . urlencode($subjects[0]); // Use only first subject
            }
            $fallbackParts[] = 'page_size=' . $pageSize;
            $url = $baseUrl . '?' . implode('&', $fallbackParts);
        }
        
        // Make the optimized API request with retry logic
        $apiResponse = makeGutenbergRequest($url);
        
        if ($apiResponse === false) {
            throw new Exception('The Project Gutenberg API is currently unavailable. Please try again in a few moments.');
        }
        
        $data = json_decode($apiResponse, true);
        
        if (!$data || !isset($data['results'])) {
            throw new Exception('Invalid response from Project Gutenberg API');
        }
        
        // Process and format the results
        $results = [];
        foreach ($data['results'] as $book) {
            // Only include books that have EPUB format and extract EPUB URL
            $epubUrl = null;
            foreach ($book['formats'] as $format => $url) {
                if (strpos($format, 'epub') !== false) {
                    $epubUrl = $url;
                    break;
                }
            }
            
            if (!$epubUrl) continue;
            
            // Extract primary author
            $authorName = 'Unknown Author';
            if (!empty($book['authors'])) {
                $authorName = $book['authors'][0]['name'];
            }
            
            // Extract subjects
            $subjects = [];
            if (!empty($book['subjects'])) {
                $subjects = array_slice($book['subjects'], 0, 3); // Limit to first 3 subjects
            }
            
            // Extract languages
            $languages = [];
            if (!empty($book['languages'])) {
                $languages = $book['languages'];
            }
            
            // Check if user already has this book (optimized query)
            $existingBookQuery = "SELECT b.id FROM books b 
                                 JOIN user_book_access uba ON b.id = uba.book_id 
                                 WHERE uba.user_id = ? AND LOWER(b.title) = LOWER(?) AND LOWER(b.author) = LOWER(?)
                                 LIMIT 1";
            $existingBook = sqlSelect1($existingBookQuery, 'iss', [$userId, $book['title'], $authorName]);
            
            $alreadyImported = !empty($existingBook);
            
            // Extract cover image URL from formats if available
            $coverImage = null;
            if (!empty($book['formats']['image/jpeg'])) {
                $coverImage = $book['formats']['image/jpeg'];
            }

            $results[] = [
                'id' => $book['id'],
                'title' => $book['title'],
                'author' => $authorName,
                'authors' => $book['authors'] ?? [], // Full author data
                'subject' => implode(', ', $subjects),
                'subjects' => $book['subjects'] ?? [], // Full subjects array for domain analysis
                'bookshelves' => $book['bookshelves'] ?? [], // Full bookshelves array for domain analysis
                'language' => implode(', ', $languages),
                'download_count' => $book['download_count'] ?? 0,
                'epub_url' => $epubUrl,
                'gutenberg_url' => "https://www.gutenberg.org/ebooks/{$book['id']}",
                'cover_image' => $coverImage,
                'already_imported' => $alreadyImported
            ];
        }
        
        $response['success'] = true;
        $response['results'] = $results;
        $response['total_count'] = $data['count'] ?? 0;
        $response['search_info'] = [
            'url_length' => strlen($url),
            'results_returned' => count($results),
            'page_size' => $pageSize
        ];
        
        // Enhanced logging with performance metrics
        $searchTerms = [];
        if ($title) $searchTerms[] = "title='$title'";
        if ($author) $searchTerms[] = "author='$author'";
        if ($subjects) $searchTerms[] = "subjects=" . implode(',', $subjects);
        $searchSummary = implode(', ', $searchTerms);
        
        flog(LEVEL_INFO, "Gutenberg search successful: $searchSummary, results=" . count($results) . ", total=" . ($data['count'] ?? 0), 'GUTENBERG_SEARCH');
        
    } else {
        $response['message'] = 'Method not allowed';
    }
    
} catch (Exception $e) {
    $response['message'] = 'Search error: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Gutenberg search API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>