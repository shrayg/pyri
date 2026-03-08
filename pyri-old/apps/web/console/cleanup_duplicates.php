#!/usr/bin/env php
<?php
/**
 * Console script to clean up duplicate books
 * Usage: php console/cleanup_duplicates.php
 */

// Include necessary files
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

// Check if running from command line
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

try {
    echo "Starting duplicate cleanup...\n\n";
    
    // Find duplicate books (same title and author)
    $duplicatesQuery = "
        SELECT ANY_VALUE(title) as title, ANY_VALUE(author) as author, COUNT(*) as count, GROUP_CONCAT(id ORDER BY id) as book_ids
        FROM books 
        GROUP BY LOWER(title), LOWER(author) 
        HAVING COUNT(*) > 1
        ORDER BY ANY_VALUE(title), ANY_VALUE(author)
    ";
    
    $duplicates = sqlSelect($duplicatesQuery, '', []);
    
    if (empty($duplicates)) {
        echo "No duplicates found.\n";
        exit(0);
    }
    
    echo "Found " . count($duplicates) . " sets of duplicate books:\n\n";
    
    foreach ($duplicates as $duplicate) {
        $bookIds = explode(',', $duplicate['book_ids']);
        $keepId = $bookIds[0]; // Keep the first (oldest) book
        $removeIds = array_slice($bookIds, 1); // Remove the rest
        
        echo "Title: {$duplicate['title']}\n";
        echo "Author: {$duplicate['author']}\n";
        echo "Count: {$duplicate['count']}\n";
        echo "Keeping book ID: $keepId\n";
        echo "Removing book IDs: " . implode(', ', $removeIds) . "\n";
        
        // Remove duplicate books and their related data in transaction batches
        foreach ($removeIds as $removeId) {
            echo "  Removing book $removeId...\n";
            
            // Begin transaction for each book removal (ACID compliance)
            mysqli_begin_transaction($dblink);
            
            try {
                // Get the file path before deletion for cleanup
                $fileQuery = "SELECT file_path FROM books WHERE id = ?";
                $fileResult = sqlSelect1($fileQuery, 'i', [$removeId]);
                
                // Delete related data first (maintaining referential integrity)
                sqlQuery("DELETE FROM user_notes WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM user_highlights WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM user_book_access WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM book_tags WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM book_content WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM book_parsing_status WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM user_reading_progress WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM user_book_preferences WHERE book_id = ?", 'i', [$removeId]);
                sqlQuery("DELETE FROM book_embeddings WHERE book_id = ?", 'i', [$removeId]);
                
                // Delete the main book record
                sqlQuery("DELETE FROM books WHERE id = ?", 'i', [$removeId]);
                
                // Commit the database transaction before file operations
                mysqli_commit($dblink);
                
                // File deletion outside transaction (file system operations can't be rolled back)
                if ($fileResult && !empty($fileResult['file_path'])) {
                    $fullPath = '/var/www/html/' . $fileResult['file_path'];
                    if (file_exists($fullPath)) {
                        if (unlink($fullPath)) {
                            echo "    Deleted file: {$fileResult['file_path']}\n";
                        } else {
                            echo "    Warning: Failed to delete file: {$fileResult['file_path']}\n";
                        }
                    }
                }
                
                echo "    Book $removeId removed successfully\n";
                
            } catch (Exception $e) {
                // Rollback transaction on any error
                mysqli_rollback($dblink);
                flog(LEVEL_ERROR, "Failed to remove duplicate book $removeId: " . $e->getMessage(), 'console');
                echo "    ERROR: Failed to remove book $removeId - " . $e->getMessage() . "\n";
                echo "    Transaction rolled back, continuing with next book...\n";
                continue; // Continue with next book instead of failing entirely
            }
        }
        
        echo "\n";
    }
    
    echo "Duplicate cleanup completed!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>