<?php
// Disable error display to prevent breaking JSON response
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json');
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

include __DIR__ . '/../config/config.inc.php';
include __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';

$response = ['success' => false, 'message' => '', 'data' => []];

// Get authenticated user ID - requires valid authentication
$userId = JWTAuth::requireAuth();

try {
    $method = $_SERVER['REQUEST_METHOD'];
    
    flog(LEVEL_INFO, "Gutenberg import request received", 'GUTENBERG_IMPORT');
    
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        
        $bookId = $input['book_id'] ?? '';
        $inputTitle = trim($input['title'] ?? '');
        $inputAuthor = trim($input['author'] ?? '');
        
        if (empty($bookId)) {
            $response['message'] = 'Book ID is required';
            echo json_encode($response);
            exit;
        }
        
        // Get book details from Gutenberg API (using local service if available)
        $gutenbergUrl = rtrim(GUTENDEX_API_URL, '/') . "/{$bookId}/";

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => [
                    'User-Agent: Pyri Library System/1.0',
                    'Accept: application/json'
                ],
                'timeout' => 10,
                'ignore_errors' => true
            ]
        ]);

        // Use custom error handler to capture warnings without @
        $fetchError = null;
        set_error_handler(function($errno, $errstr) use (&$fetchError) {
            $fetchError = $errstr;
            return true; // Suppress the PHP warning
        });
        $apiResponse = file_get_contents($gutenbergUrl, false, $context);
        restore_error_handler();

        if ($apiResponse === FALSE) {
            $errorMsg = $fetchError ?: 'Unknown error';
            flog(LEVEL_ERROR, "Failed to fetch Gutenberg book ID $bookId: $errorMsg", 'GUTENBERG_IMPORT');
            throw new Exception('Failed to get book details from Project Gutenberg. The book may not exist or be unavailable.');
        }

        // Check HTTP response headers for error status
        if (!empty($http_response_header)) {
            $statusLine = $http_response_header[0];
            preg_match('{HTTP\/\S+\s+(\d+)}', $statusLine, $match);
            $statusCode = isset($match[1]) ? (int)$match[1] : 0;

            if ($statusCode === 404) {
                throw new Exception('Book not found on Project Gutenberg. Please check the book ID.');
            } elseif ($statusCode >= 400) {
                throw new Exception('Project Gutenberg API error. Please try again later.');
            }
        }
        
        $bookData = json_decode($apiResponse, true);
        
        if (!$bookData) {
            throw new Exception('Invalid book data from Project Gutenberg');
        }
        
        // Use the actual title and author from the API, not user input
        $title = $bookData['title'];
        
        // Truncate title if longer than 500 characters (database limit)
        if (strlen($title) > 500) {
            $title = substr($title, 0, 497) . '...';
            flog(LEVEL_INFO, "Title truncated from " . strlen($bookData['title']) . " to 500 characters for book ID: $bookId", 'GUTENBERG_IMPORT');
        }
        
        // Get primary author from API
        $primaryAuthor = 'Unknown Author';
        if (!empty($bookData['authors'])) {
            $primaryAuthor = $bookData['authors'][0]['name'];
        }
        
        // Find EPUB download URL
        $epubUrl = null;
        foreach ($bookData['formats'] as $format => $url) {
            if (strpos($format, 'epub') !== false && strpos($format, 'zip') !== false) {
                $epubUrl = $url;
                break;
            }
        }
        
        if (!$epubUrl) {
            throw new Exception('EPUB format not available for this book');
        }
        
        // Primary author already set above from API data
        
        // Check if user already has this book (by title and author)
        // Use a more robust check that accounts for different author name formats
        // Only check non-deleted books - allow re-importing soft-deleted books
        $duplicateCheck = "SELECT b.id, b.title, b.author FROM books b
                          JOIN user_book_access uba ON b.id = uba.book_id
                          WHERE uba.user_id = ? AND LOWER(b.title) = LOWER(?) AND uba.deleted_at IS NULL";
        $existingBooks = sqlSelect($duplicateCheck, 'is', [$userId, $title]);
        
        // Check for author match with different formats (e.g., "Carroll, Lewis" vs "Lewis Carroll")
        foreach ($existingBooks as $existingBook) {
            $dbAuthor = strtolower($existingBook['author']);
            $newAuthor = strtolower($primaryAuthor);
            
            // Check exact match
            if ($dbAuthor === $newAuthor) {
                throw new Exception("You already have this book in your library: \"" . $existingBook['title'] . "\"");
            }
            
            // Check if it's the same author in different format (Last, First vs First Last)
            $dbParts = array_map('trim', explode(',', $dbAuthor));
            $newParts = array_map('trim', explode(',', $newAuthor));
            
            if (count($dbParts) == 2 && count($newParts) == 1) {
                // DB has "Last, First" format, new has "First Last" format
                $dbReversed = trim($dbParts[1]) . ' ' . trim($dbParts[0]);
                if ($dbReversed === $newAuthor) {
                    throw new Exception("You already have this book in your library: \"" . $existingBook['title'] . "\"");
                }
            } elseif (count($dbParts) == 1 && count($newParts) == 2) {
                // DB has "First Last" format, new has "Last, First" format
                $newReversed = trim($newParts[1]) . ' ' . trim($newParts[0]);
                if ($dbAuthor === $newReversed) {
                    throw new Exception("You already have this book in your library: \"" . $existingBook['title'] . "\"");
                }
            }
        }
        
        // Create user-specific directory if it doesn't exist
        $downloadDir = createUserUploadDirectory($userId);
        
        // Generate standardized filename to prevent conflicts
        $timestamp = date('YmdHis');
        $randomSuffix = substr(md5(uniqid()), 0, 8);
        $fileName = "gutenberg_{$bookId}_{$timestamp}_{$randomSuffix}.epub";
        $filePath = $downloadDir . $fileName;
        $relativeFilePath = "books/user_uploads/user{$userId}/" . $fileName;
        
        // Download with very generous timeout for large books
        set_time_limit(1800); // 30 minutes for download and processing
        ini_set('max_execution_time', 1800); // Ensure PHP doesn't timeout
        
        $downloadContext = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => [
                    'User-Agent: Pyri Library System/1.0'
                ],
                'timeout' => 900 // 15 minutes for network download
            ]
        ]);
        
        $fileContent = file_get_contents($epubUrl, false, $downloadContext);
        
        if ($fileContent === FALSE) {
            throw new Exception('Failed to download EPUB file');
        }
        
        $bytesWritten = file_put_contents($filePath, $fileContent);
        
        if ($bytesWritten === FALSE) {
            throw new Exception('Failed to save EPUB file');
        }
        
        // Ensure file is fully written and accessible - wait up to 3 seconds with retries
        $maxRetries = 6;
        $retryCount = 0;
        while ($retryCount < $maxRetries) {
            if (file_exists($filePath) && filesize($filePath) === $bytesWritten) {
                break;
            }
            usleep(500000); // Wait 0.5 seconds
            $retryCount++;
        }
        
        if ($retryCount >= $maxRetries) {
            throw new Exception('File not properly saved after multiple attempts');
        }
        
        // Extract additional metadata
        $subjects = [];
        if (!empty($bookData['subjects'])) {
            $subjects = $bookData['subjects'];
        }
        
        $languages = [];
        if (!empty($bookData['languages'])) {
            $languages = $bookData['languages'];
        }
        
        // Primary author already set above during duplicate checking
        
        // Determine genre from subjects
        $genre = null;
        $genreMap = [
            'fiction' => 'Fiction',
            'science fiction' => 'Science Fiction',
            'fantasy' => 'Fantasy',
            'mystery' => 'Mystery',
            'romance' => 'Romance',
            'history' => 'History',
            'biography' => 'Biography',
            'poetry' => 'Poetry',
            'drama' => 'Drama',
            'philosophy' => 'Philosophy'
        ];
        
        foreach ($subjects as $subject) {
            $subjectLower = strtolower($subject);
            foreach ($genreMap as $key => $genreName) {
                if (strpos($subjectLower, $key) !== false) {
                    $genre = $genreName;
                    break 2;
                }
            }
        }
        
        // Get or create genre
        $genreId = null;
        if ($genre) {
            $genreQuery = "SELECT id FROM genres WHERE name = ?";
            $genreResult = sqlSelect1($genreQuery, 's', [$genre]);
            if ($genreResult) {
                $genreId = $genreResult['id'];
            } else {
                // Create new genre
                $createGenreQuery = "INSERT INTO genres (name) VALUES (?)";
                $genreId = sqlQuery($createGenreQuery, 's', [$genre]);
            }
        }
        
        // Insert book into database
        $insertQuery = "INSERT INTO books (title, author, format, file_path, genre_id, description, 
                                          book_type, uploaded_by, file_size, isbn, total_pages) 
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $description = "Downloaded from Project Gutenberg (ID: {$bookId}). Subjects: " . implode(', ', array_slice($subjects, 0, 5));
        
        $newBookId = sqlQuery($insertQuery, 'ssssissiiis', [
            $title,
            $primaryAuthor,
            'epub',
            $relativeFilePath,
            $genreId,
            $description,
            'public_domain',
            $userId,
            $bytesWritten,
            null, // ISBN
            null  // Total pages - will be calculated by parser
        ]);
        
        // Give user access to the book
        $accessQuery = "INSERT INTO user_book_access (user_id, book_id, access_type) VALUES (?, ?, 'owner')";
        sqlQuery($accessQuery, 'ii', [$userId, $newBookId]);
        
        // Tag the book with Project Gutenberg tag
        $tagQuery = "INSERT IGNORE INTO book_tags (book_id, tag_type) VALUES (?, ?)";
        sqlQuery($tagQuery, 'is', [$newBookId, 'gutenberg']);
        
        // Parse the book immediately after import
        flog(LEVEL_INFO, "Book imported successfully, starting parsing: '$title' (ID: $newBookId)", 'GUTENBERG_IMPORT');
        
        require_once '../components/BookContentParser.php';
        try {
            // Start output buffering to capture any warnings/errors
            ob_start();
            
            $pdo = new PDO("mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE, MYSQL_USERNAME, MYSQL_PASSWORD);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            $parser = new BookContentParser($pdo);
            $parseResult = $parser->parseBook($newBookId);
            
            // Clean any output that may have been generated
            $capturedOutput = ob_get_clean();
            if (!empty($capturedOutput)) {
                flog(LEVEL_WARNING, "Captured output during parsing: " . $capturedOutput);
            }
            
            if ($parseResult['success']) {
                flog(LEVEL_INFO, "Successfully parsed Gutenberg book: '$title' (ID: $newBookId)", 'PARSING');
                $parsingStatus = 'completed';
                $parsingMessage = 'Book parsed successfully with cover image and content extracted';
            } else {
                flog(LEVEL_WARNING, "Failed to parse Gutenberg book: '$title' - " . $parseResult['message'], 'PARSING');
                $parsingStatus = 'failed';
                $parsingMessage = $parseResult['message'];
            }
        } catch (Exception $parseException) {
            // Clean any output that may have been generated
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            
            flog(LEVEL_ERROR, "Error parsing Gutenberg book: " . $parseException->getMessage(), 'PARSING');
            $parsingStatus = 'failed';
            $parsingMessage = $parseException->getMessage();
        }
        
        $response['success'] = true;
        $response['message'] = 'Book downloaded and imported successfully. ' . ($parsingMessage ?? 'Processing completed.');
        $response['data'] = [
            'book_id' => $newBookId,
            'title' => $title,
            'author' => $primaryAuthor,
            'file_size' => $bytesWritten,
            'gutenberg_id' => $bookId,
            'status' => 'imported',
            'parsing_status' => $parsingStatus ?? 'completed'
        ];
        
        // Log the import
        flog(LEVEL_INFO, "Imported Gutenberg book: '$title' (ID: $bookId) for user $userId", 'GUTENBERG_IMPORT');
        
    } else {
        $response['message'] = 'Method not allowed';
    }
    
} catch (Exception $e) {
    // Clean up file if it was created
    if (isset($filePath) && file_exists($filePath)) {
        unlink($filePath);
    }
    
    $response['message'] = 'Import error: ' . $e->getMessage();
    flog(LEVEL_ERROR, 'Gutenberg import API error: ' . $e->getMessage(), 'API');
}

echo json_encode($response);
?>