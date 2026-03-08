#!/usr/bin/env php
<?php
/**
 * Console script to clean up duplicate books with different author name formats
 * Usage: php console/cleanup_author_duplicates.php
 */

// Include necessary files
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';

// Check if running from command line
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

function normalizeAuthor($author) {
    $author = strtolower(trim($author));
    
    // Handle "Last, First" format
    if (strpos($author, ',') !== false) {
        $parts = array_map('trim', explode(',', $author));
        if (count($parts) == 2) {
            return trim($parts[1]) . ' ' . trim($parts[0]);
        }
    }
    
    return $author;
}

try {
    echo "Starting author format duplicate cleanup...\n\n";
    
    // Get all books
    $allBooks = sqlSelect("SELECT id, title, author FROM books ORDER BY title, id", '', []);
    
    $duplicates = [];
    $processed = [];
    
    foreach ($allBooks as $book1) {
        if (in_array($book1['id'], $processed)) continue;
        
        $normalizedAuthor1 = normalizeAuthor($book1['author']);
        $normalizedTitle1 = strtolower(trim($book1['title']));
        
        $duplicateGroup = [$book1];
        $processed[] = $book1['id'];
        
        foreach ($allBooks as $book2) {
            if ($book1['id'] == $book2['id'] || in_array($book2['id'], $processed)) continue;
            
            $normalizedAuthor2 = normalizeAuthor($book2['author']);
            $normalizedTitle2 = strtolower(trim($book2['title']));
            
            if ($normalizedTitle1 === $normalizedTitle2 && $normalizedAuthor1 === $normalizedAuthor2) {
                $duplicateGroup[] = $book2;
                $processed[] = $book2['id'];
            }
        }
        
        if (count($duplicateGroup) > 1) {
            $duplicates[] = $duplicateGroup;
        }
    }
    
    if (empty($duplicates)) {
        echo "No author format duplicates found.\n";
        exit(0);
    }
    
    echo "Found " . count($duplicates) . " sets of author format duplicate books:\n\n";
    
    foreach ($duplicates as $duplicateGroup) {
        $keepBook = $duplicateGroup[0]; // Keep the first (oldest) book
        $removeBooks = array_slice($duplicateGroup, 1);
        
        echo "Title: {$keepBook['title']}\n";
        echo "Normalized Author: " . normalizeAuthor($keepBook['author']) . "\n";
        echo "Count: " . count($duplicateGroup) . "\n";
        echo "Keeping book ID: {$keepBook['id']} (Author: {$keepBook['author']})\n";
        
        foreach ($removeBooks as $removeBook) {
            echo "Removing book ID: {$removeBook['id']} (Author: {$removeBook['author']})\n";
            
            // Begin transaction for author duplicate removal (ACID compliance)
            mysqli_begin_transaction($dblink);
            
            try {
                // Get the file path before deletion for cleanup
                $fileQuery = "SELECT file_path FROM books WHERE id = ?";
                $fileResult = sqlSelect1($fileQuery, 'i', [$removeBook['id']]);
                
                // Merge user data to the kept book before deletion
                // Transfer user notes to the kept book
                sqlQuery("UPDATE user_notes SET book_id = ? WHERE book_id = ? AND NOT EXISTS (SELECT 1 FROM user_notes un2 WHERE un2.book_id = ? AND un2.user_id = user_notes.user_id AND un2.page_number = user_notes.page_number)", 'iii', [$keepBook['id'], $removeBook['id'], $keepBook['id']]);
                
                // Transfer user highlights to the kept book  
                sqlQuery("UPDATE user_highlights SET book_id = ? WHERE book_id = ? AND NOT EXISTS (SELECT 1 FROM user_highlights uh2 WHERE uh2.book_id = ? AND uh2.user_id = user_highlights.user_id AND uh2.page_number = user_highlights.page_number AND uh2.highlight_text = user_highlights.highlight_text)", 'iii', [$keepBook['id'], $removeBook['id'], $keepBook['id']]);
                
                // Transfer reading progress (keep the furthest progress)
                sqlQuery("INSERT INTO user_reading_progress (user_id, book_id, current_page, progress_percentage, last_read_at) 
                          SELECT urp.user_id, ?, 
                                 GREATEST(urp.current_page, COALESCE(existing.current_page, 0)), 
                                 GREATEST(urp.progress_percentage, COALESCE(existing.progress_percentage, 0)), 
                                 GREATEST(urp.last_read_at, COALESCE(existing.last_read_at, urp.last_read_at))
                          FROM user_reading_progress urp
                          LEFT JOIN user_reading_progress existing ON existing.user_id = urp.user_id AND existing.book_id = ?
                          WHERE urp.book_id = ?
                          ON DUPLICATE KEY UPDATE 
                            current_page = GREATEST(VALUES(current_page), current_page),
                            progress_percentage = GREATEST(VALUES(progress_percentage), progress_percentage),
                            last_read_at = GREATEST(VALUES(last_read_at), last_read_at)", 'iii', [$keepBook['id'], $keepBook['id'], $removeBook['id']]);
                
                // Transfer user book preferences (merge preferences, keeping existing ones on conflicts)
                sqlQuery("INSERT IGNORE INTO user_book_preferences (user_id, book_id, font_size, theme, reading_mode, created_at, updated_at)
                          SELECT user_id, ?, font_size, theme, reading_mode, created_at, updated_at 
                          FROM user_book_preferences WHERE book_id = ?", 'ii', [$keepBook['id'], $removeBook['id']]);
                
                // Delete remaining related data that wasn't transferred
                sqlQuery("DELETE FROM user_notes WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM user_highlights WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM user_book_access WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM book_tags WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM book_content WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM book_parsing_status WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM user_reading_progress WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM user_book_preferences WHERE book_id = ?", 'i', [$removeBook['id']]);
                sqlQuery("DELETE FROM book_embeddings WHERE book_id = ?", 'i', [$removeBook['id']]);
                
                // Delete the duplicate book record
                sqlQuery("DELETE FROM books WHERE id = ?", 'i', [$removeBook['id']]);
                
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
                
                echo "    Book {$removeBook['id']} removed successfully (user data merged to book {$keepBook['id']})\n";
                
            } catch (Exception $e) {
                // Rollback transaction on any error
                mysqli_rollback($dblink);
                flog(LEVEL_ERROR, "Failed to remove author duplicate book {$removeBook['id']}: " . $e->getMessage(), 'console');
                echo "    ERROR: Failed to remove book {$removeBook['id']} - " . $e->getMessage() . "\n";
                echo "    Transaction rolled back, continuing with next book...\n";
                continue; // Continue with next book instead of failing entirely
            }
        }
        
        echo "\n";
    }
    
    echo "Author format duplicate cleanup completed!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>