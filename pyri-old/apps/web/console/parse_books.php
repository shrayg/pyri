#!/usr/bin/env php
<?php
/**
 * Console script to parse book files and add content to search database
 * Usage: php console/parse_books.php [book_id|all]
 */

// Check if running from command line first
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

// Set memory limit for parsing large books (1GB)
ini_set('memory_limit', '1024M');

// Include necessary files
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';
require_once __DIR__ . '/../components/BookContentParser.php';

// Output memory limit after config is loaded
echo "Memory limit set to: " . ini_get('memory_limit') . "\n";

// Get command line arguments
$options = getopt('', ['book-id:', 'all', 'help', 'status', 'force']);

// Show help
if (isset($options['help'])) {
    showHelp();
    exit(0);
}

// Show parsing status
if (isset($options['status'])) {
    showParsingStatus();
    exit(0);
}

try {
    // Initialize database connection
    $db = new PDO(
        "mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE,
        MYSQL_USERNAME,
        MYSQL_PASSWORD,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    
    // Initialize parser
    $parser = new BookContentParser($db);
    
    // Determine which books to parse
    if (isset($options['book-id'])) {
        $bookId = (int)$options['book-id'];
        parseBook($parser, $bookId, isset($options['force']));
    } elseif (isset($options['all'])) {
        parseAllBooks($parser, isset($options['force']));
    } else {
        echo "Please specify --book-id=<id> or --all\n";
        echo "Use --help for more information\n";
        exit(1);
    }
    
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'getaddrinfo') !== false || strpos($e->getMessage(), 'Name or service not known') !== false) {
        echo "Database Connection Error: Cannot connect to MySQL server.\n";
        echo "This script is configured for a Docker environment (mysql:3306).\n";
        echo "For local development, you may need to:\n";
        echo "  1. Update MYSQL_SERVER_ADDRESS in config/config.inc.php to 'localhost:3306'\n";
        echo "  2. Ensure MySQL is running on your local machine\n";
        echo "  3. Verify database credentials are correct\n";
    } else {
        echo "Database Error: " . $e->getMessage() . "\n";
    }
    exit(1);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}

/**
 * Parse a single book
 */
function parseBook($parser, $bookId, $force = false) {
    echo "Parsing book ID: $bookId\n";

    // Check if already parsed (this is a reparse scenario)
    $isReparse = $parser->isBookParsed($bookId);

    if (!$force && $isReparse) {
        echo "Book already parsed. Use --force to reparse.\n";
        return;
    }

    $result = $parser->parseBook($bookId);

    if ($result['success']) {
        echo "✓ Book parsed successfully\n";
        if (isset($result['stats'])) {
            echo "  - Chapters: " . ($result['stats']['total_chapters'] ?? 0) . "\n";
            echo "  - Words: " . ($result['stats']['total_words'] ?? 0) . "\n";
            echo "  - Method: " . ($result['stats']['parsing_method'] ?? 'unknown') . "\n";
        }
        if (isset($result['duplicate_removed']) && $result['duplicate_removed']) {
            echo "  - Duplicate removed: Book ID " . ($result['duplicate_id'] ?? 'unknown') . "\n";
        }

        // Highlights are now sent directly with book upload/add in BookContentParser
        // No need to queue them separately
        if ($force && $isReparse) {
            echo "  - Reparsing detected. Highlights will be sent with book upload to microservice.\n";
        }
    } else {
        echo "✗ Failed to parse book: " . $result['message'] . "\n";
    }
}

/**
 * Parse all books
 */
function parseAllBooks($parser, $force = false) {
    try {
        // Initialize database connection
        $db = new PDO(
            "mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE,
            MYSQL_USERNAME,
            MYSQL_PASSWORD,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        echo "Database Connection Error in parseAllBooks function.\n";
        echo "Error: " . $e->getMessage() . "\n";
        return;
    }
    
    echo "Parsing all books...\n";
    
    // Get all books
    $sql = "SELECT id, title, author, format FROM books ORDER BY id";
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $books = $stmt->fetchAll();
    
    if (empty($books)) {
        echo "No books found in database.\n";
        return;
    }
    
    $totalBooks = count($books);
    $parsed = 0;
    $skipped = 0;
    $failed = 0;
    
    echo "Found $totalBooks books to process\n\n";
    
    foreach ($books as $book) {
        echo "Processing: {$book['title']} (ID: {$book['id']}) [{$book['format']}]\n";

        // Check if already parsed
        $isReparse = $parser->isBookParsed($book['id']);

        if (!$force && $isReparse) {
            echo "  → Already parsed, skipping\n";
            $skipped++;
            continue;
        }

        $result = $parser->parseBook($book['id']);

        if ($result['success']) {
            echo "  ✓ Parsed successfully";
            if (isset($result['stats'])) {
                echo " ({$result['stats']['total_words']} words, {$result['stats']['total_chapters']} chapters)";
            }
            echo "\n";
            $parsed++;

            // Highlights are now sent directly with book upload/add in BookContentParser
            // No need to queue them separately
            if ($force && $isReparse) {
                echo "  → Reparsing detected. Highlights will be sent with book upload to microservice.\n";
            }
        } else {
            echo "  ✗ Failed: " . $result['message'] . "\n";
            $failed++;
        }

        echo "\n";
    }
    
    echo "=== Summary ===\n";
    echo "Total books: $totalBooks\n";
    echo "Parsed: $parsed\n";
    echo "Skipped: $skipped\n";
    echo "Failed: $failed\n";
}

/**
 * Show parsing status for all books
 */
function showParsingStatus() {
    try {
        // Initialize database connection
        $db = new PDO(
            "mysql:host=" . MYSQL_SERVER_ADDRESS . ";dbname=" . MYSQL_DATABASE,
            MYSQL_USERNAME,
            MYSQL_PASSWORD,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        echo "Database Connection Error in showParsingStatus function.\n";
        echo "Error: " . $e->getMessage() . "\n";
        return;
    }
    
    echo "Book Parsing Status\n";
    echo "===================\n\n";
    
    $sql = "
        SELECT b.id, b.title, b.format, 
               bps.parsing_status, bps.total_words, bps.total_chapters, 
               bps.parsing_method, bps.error_message,
               bps.completed_at
        FROM books b
        LEFT JOIN book_parsing_status bps ON b.id = bps.book_id
        ORDER BY b.id
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute();
    $books = $stmt->fetchAll();
    
    if (empty($books)) {
        echo "No books found.\n";
        return;
    }
    
    $statusCounts = ['completed' => 0, 'pending' => 0, 'processing' => 0, 'failed' => 0];
    
    foreach ($books as $book) {
        $status = $book['parsing_status'] ?? 'pending';
        $statusCounts[$status]++;
        
        printf("%-4d %-50s %-8s %-10s", 
            $book['id'], 
            substr($book['title'], 0, 50), 
            $book['format'], 
            $status
        );
        
        if ($status === 'completed') {
            printf(" (%d words, %d chapters)", 
                $book['total_words'] ?? 0, 
                $book['total_chapters'] ?? 0
            );
        } elseif ($status === 'failed') {
            printf(" - %s", substr($book['error_message'] ?? '', 0, 50));
        }
        
        echo "\n";
    }
    
    echo "\n=== Summary ===\n";
    foreach ($statusCounts as $status => $count) {
        echo ucfirst($status) . ": $count\n";
    }
}

/**
 * Show help information
 */
function showHelp() {
    echo "Book Content Parser Console Script\n";
    echo "==================================\n\n";
    echo "Usage:\n";
    echo "  php console/parse_books.php [OPTIONS]\n\n";
    echo "Options:\n";
    echo "  --book-id=<id>   Parse specific book by ID\n";
    echo "  --all            Parse all books in database\n";
    echo "  --force          Force reparse even if already parsed\n";
    echo "  --status         Show parsing status for all books\n";
    echo "  --help           Show this help message\n\n";
    echo "Examples:\n";
    echo "  php console/parse_books.php --book-id=1\n";
    echo "  php console/parse_books.php --all\n";
    echo "  php console/parse_books.php --all --force\n";
    echo "  php console/parse_books.php --status\n";
}
?>