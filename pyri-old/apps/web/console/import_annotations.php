<?php
/**
 * Console script to import annotations from a file into the database
 * 
 * Usage: php import_annotations.php --import-id=<import_id>
 */

// Increase memory and time limits for large imports
ini_set('memory_limit', '512M');
set_time_limit(0);
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';
require_once __DIR__ . '/../api/shared/logging.inc.php';

// Parse command line arguments
$importId = null;
$keepFile = false;
$replaceHighlights = false;

foreach ($argv as $arg) {
    if (strpos($arg, '--import-id=') === 0) {
        $importId = (int)substr($arg, 12);
    } elseif ($arg === '--keep-file') {
        $keepFile = true;
    } elseif ($arg === '--replace-highlights') {
        $replaceHighlights = true;
    }
}

if (!$importId) {
    flog(LEVEL_ERROR, "Missing required --import-id parameter", 'ANNOTATION_IMPORT');
    echo "Usage: php import_annotations.php --import-id=<import_id> [--keep-file] [--replace-highlights]\n";
    echo "  --import-id=<id>     The import ID to process\n";
    echo "  --keep-file          Skip file deletion after import (useful for testing)\n";
    echo "  --replace-highlights Delete existing annotations before importing new ones\n";
    exit(1);
}

flog(LEVEL_INFO, "Starting annotation import for import_id: $importId", 'ANNOTATION_IMPORT');
echo "Starting annotation import for import_id: $importId\n";

try {
    $pdo = getDbConnection();
    
    // Get import job details and file content
    $stmt = $pdo->prepare("
        SELECT ais.*, uf.file_content, uf.source_type, u.email, b.title as book_title 
        FROM annotation_import_status ais
        JOIN annotation_import_files uf ON ais.id = uf.import_id
        JOIN users u ON ais.user_id = u.id 
        JOIN books b ON ais.book_id = b.id 
        WHERE ais.id = ?
    ");
    $stmt->execute([$importId]);
    $importJob = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$importJob) {
        flog(LEVEL_ERROR, "Import job not found: $importId", 'ANNOTATION_IMPORT');
        echo "ERROR: Import job not found: $importId\n";
        exit(1);
    }
    
    if ($importJob['import_status'] !== 'pending') {
        flog(LEVEL_WARNING, "Import job $importId is not pending (status: {$importJob['import_status']})", 'ANNOTATION_IMPORT');
        echo "WARNING: Import job $importId is not pending (status: {$importJob['import_status']})\n";
        exit(1);
    }
    
    // Update status to processing
    updateImportStatus($pdo, $importId, 'processing');
    
    $user_id = $importJob['user_id'];
    $book_id = $importJob['book_id'];
    $file_content = $importJob['file_content'];
    
    flog(LEVEL_INFO, "Processing annotation import for user {$user_id}, book '{$importJob['book_title']}' (ID: {$book_id})", 'ANNOTATION_IMPORT');
    echo "Processing annotation import for user {$user_id}, book '{$importJob['book_title']}' (ID: {$book_id})\n";
    
    // Load annotation parsers
    require_once __DIR__ . '/../components/parsers/notes/AnnotationTextMatcher.php';
    
    // Determine which parser to use based on source type
    $source_type = $importJob['source_type'] ?? 'google_play_books';
    $parser = null;
    
    switch ($source_type) {
        case 'kindle_notebook':
            require_once __DIR__ . '/../components/parsers/notes/KindleNotebookParser.php';
            echo "Parsing Kindle Notebook HTML file...\n";
            $parser = new KindleNotebookParser();
            break;
            
        case 'google_play_books':
        default:
            require_once __DIR__ . '/../components/parsers/notes/GooglePlayBooksParser.php';
            echo "Parsing Google Play Books markdown file...\n";
            $parser = new GooglePlayBooksParser();
            break;
    }
    
    $annotationsGenerator = $parser->parseContent($file_content);
    echo "File parsing completed. Starting annotation matching...\n";

    // Delete existing annotations if replace mode is enabled
    if ($replaceHighlights) {
        echo "Replace mode enabled. Deleting existing annotations...\n";
        require_once __DIR__ . '/../api/shared/transaction_helpers.php';
        
        try {
            $deleteResult = executeInTransaction(function($pdo) use ($book_id, $user_id) {
                // Get counts before deletion for logging
                $notesCountStmt = $pdo->prepare("SELECT COUNT(*) as count FROM user_notes WHERE book_id = ? AND user_id = ?");
                $notesCountStmt->execute([$book_id, $user_id]);
                $notesCount = $notesCountStmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                $highlightsCountStmt = $pdo->prepare("SELECT COUNT(*) as count FROM highlights WHERE book_id = ? AND user_id = ?");
                $highlightsCountStmt->execute([$book_id, $user_id]);
                $highlightsCount = $highlightsCountStmt->fetch(PDO::FETCH_ASSOC)['count'];
                
                // Delete existing annotations (user_notes first due to foreign key)
                $deleteNotesStmt = $pdo->prepare("DELETE FROM user_notes WHERE book_id = ? AND user_id = ?");
                $deleteNotesStmt->execute([$book_id, $user_id]);
                $notesDeleted = $deleteNotesStmt->rowCount();
                
                // Delete existing highlights
                $deleteHighlightsStmt = $pdo->prepare("DELETE FROM highlights WHERE book_id = ? AND user_id = ?");
                $deleteHighlightsStmt->execute([$book_id, $user_id]);
                $highlightsDeleted = $deleteHighlightsStmt->rowCount();
                
                return [
                    'deleted_count' => $notesCount + $highlightsCount,
                    'notes_deleted' => $notesDeleted,
                    'highlights_deleted' => $highlightsDeleted
                ];
            });
            
            echo "Successfully deleted {$deleteResult['deleted_count']} existing annotations.\n";
            flog(LEVEL_INFO, "Deleted {$deleteResult['deleted_count']} existing annotations for replace import (import_id: $importId)", 'ANNOTATION_IMPORT');

            // Queue job to delete highlights from microservice
            try {
                require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
                $jobQueue = new BackgroundJobQueue();

                $deleteJobId = $jobQueue->queueDeleteAllHighlightsJob($user_id, $book_id);

                if ($deleteJobId) {
                    $jobIdStr = is_array($deleteJobId) ? (isset($deleteJobId['id']) ? $deleteJobId['id'] : json_encode($deleteJobId)) : $deleteJobId;
                    flog(LEVEL_INFO, "Delete all highlights job {$jobIdStr} queued for user {$user_id}, book {$book_id}", 'ANNOTATION_IMPORT');
                    echo "Queued job to remove highlights from microservice.\n";
                } else {
                    flog(LEVEL_WARNING, "Failed to queue delete all highlights job for user {$user_id}, book {$book_id}", 'ANNOTATION_IMPORT');
                    echo "Warning: Failed to queue microservice cleanup job.\n";
                }
            } catch (Exception $e) {
                flog(LEVEL_ERROR, "Error queueing delete all highlights job: " . $e->getMessage(), 'ANNOTATION_IMPORT');
                echo "Warning: Error queueing microservice cleanup job: " . $e->getMessage() . "\n";
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to delete existing annotations: " . $e->getMessage(), 'ANNOTATION_IMPORT');
            echo "Error: Failed to delete existing annotations: " . $e->getMessage() . "\n";
            exit(1);
        }
    }

    // Process and import annotations using the generator directly
    $importResults = importAnnotations($pdo, $user_id, $book_id, $annotationsGenerator, $importId, $parser, $file_content);

    flog(LEVEL_INFO, "Import completed: {$importResults['imported_count']}/{$importResults['total_count']} annotations", 'ANNOTATION_IMPORT');
    echo "Import completed: {$importResults['imported_count']}/{$importResults['total_count']} annotations\n";
    echo "  - Imported: {$importResults['imported_count']}\n";
    echo "  - Unmatched: {$importResults['unmatched_count']}\n";
    echo "  - Skipped duplicates: {$importResults['skipped_duplicates']}\n";

    // Update import status to completed
    updateImportStatus($pdo, $importId, 'completed', $importResults);

    // Queue batch highlight import job for microservice processing
    if ($importResults['imported_count'] > 0) {
        try {
            require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
            $jobQueue = new BackgroundJobQueue();

            $batchJobId = $jobQueue->queueBatchHighlightImportJob($importId, $user_id, $book_id);

            if ($batchJobId) {
                // Handle array return value from Job_Queue
                $jobIdStr = is_array($batchJobId) ? (isset($batchJobId['id']) ? $batchJobId['id'] : json_encode($batchJobId)) : $batchJobId;
                flog(LEVEL_INFO, "Batch highlight import job {$jobIdStr} queued for import {$importId}", 'ANNOTATION_IMPORT');
                echo "Batch highlight import job queued for microservice processing.\n";
            } else {
                flog(LEVEL_WARNING, "Failed to queue batch highlight import job for import {$importId}", 'ANNOTATION_IMPORT');
                echo "Warning: Failed to queue batch highlight import job.\n";
            }
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error queueing batch highlight import job for import {$importId}: " . $e->getMessage(), 'ANNOTATION_IMPORT');
            echo "Warning: Error queueing batch highlight import job: " . $e->getMessage() . "\n";
        }
    }

    // Clean up file content (unless --keep-file flag is used)
    if (!$keepFile) {
        $stmt = $pdo->prepare("DELETE FROM annotation_import_files WHERE import_id = ?");
        $stmt->execute([$importId]);
        echo "File content cleaned up.\n";
    } else {
        echo "File content preserved for testing (--keep-file flag used).\n";
    }
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, "Annotation import failed for import_id $importId: " . $e->getMessage(), 'ANNOTATION_IMPORT');
    echo "ERROR: Annotation import failed for import_id $importId: " . $e->getMessage() . "\n";
    
    if (isset($pdo) && isset($importId)) {
        updateImportStatus($pdo, $importId, 'failed', [], $e->getMessage());
    }
    
    exit(1);
}

/**
 * Update import status in database
 */
function updateImportStatus($pdo, $importId, $status, $data = [], $errorMessage = null) {
    $updateData = [
        'import_status' => $status,
        'updated_at' => date('Y-m-d H:i:s')
    ];
    
    if ($status === 'processing') {
        $updateData['started_at'] = date('Y-m-d H:i:s');
    } elseif (in_array($status, ['completed', 'failed'])) {
        $updateData['completed_at'] = date('Y-m-d H:i:s');
    }
    
    if (!empty($data)) {
        if (isset($data['total_count'])) $updateData['total_annotations'] = $data['total_count'];
        if (isset($data['imported_count'])) $updateData['imported_count'] = $data['imported_count'];
        if (isset($data['unmatched_count'])) $updateData['unmatched_count'] = $data['unmatched_count'];
        if (isset($data['skipped_duplicates'])) $updateData['skipped_duplicates'] = $data['skipped_duplicates'];
    }
    
    if ($errorMessage) {
        $updateData['error_message'] = $errorMessage;
    }
    
    $setClause = [];
    $values = [];
    foreach ($updateData as $key => $value) {
        $setClause[] = "$key = ?";
        $values[] = $value;
    }
    $values[] = $importId;
    
    $query = "UPDATE annotation_import_status SET " . implode(', ', $setClause) . " WHERE id = ?";
    $stmt = $pdo->prepare($query);
    $stmt->execute($values);
}

/**
 * Convert HTML content to frontend-equivalent text (mimics DOM textContent extraction)
 * This matches exactly how the frontend calculates character positions using TreeWalker
 */
function htmlContentToFrontendText($htmlContent) {
    // Create a DOM document to process HTML the same way browsers do
    $dom = new DOMDocument('1.0', 'UTF-8');
    
    // Suppress errors for malformed HTML
    libxml_use_internal_errors(true);
    
    // Load HTML content the same way browsers do
    $dom->loadHTML('<!DOCTYPE html><html><body>' . $htmlContent . '</body></html>', 
                   LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    
    libxml_clear_errors();
    
    // Extract text content the same way browsers do (textContent property)
    $body = $dom->getElementsByTagName('body')->item(0);
    
    return $body->textContent;
}

function getBookContent($pdo, $book_id) {
    // Get all chapters for this book with memory protection - NO TRUNCATION for import accuracy
    $stmt = $pdo->prepare("
        SELECT chapter_number, content_text as content
        FROM book_content 
        WHERE book_id = ? AND content_type = 'chapter'
        ORDER BY chapter_number
        LIMIT 50
    ");
    $stmt->execute([$book_id]);
    
    $chapters = [];
    $totalSize = 0;
    $maxMemory = 10 * 1024 * 1024; // 10MB limit for import accuracy
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Convert HTML to frontend-equivalent DOM text for accurate character positions
        $frontendText = htmlContentToFrontendText($row['content']);
        $contentSize = mb_strlen($frontendText, 'UTF-8');
        
        // Memory protection: stop loading if we exceed limit
        if ($totalSize + $contentSize > $maxMemory) {
            flog(LEVEL_WARNING, "Content loading stopped at 10MB limit for book {$book_id}", 'ANNOTATION_IMPORT');
            break;
        }
        
        $chapters[$row['chapter_number']] = $frontendText;
        $totalSize += $contentSize;
    }
    
    return $chapters;
}

function importAnnotations($pdo, $user_id, $book_id, $annotations, $importId, $parser = null, $file_content = null) {
    echo "Initializing annotation text matcher for book $book_id...\n";
    $matcher = new AnnotationTextMatcher($book_id, $pdo);
    
    $imported_count = 0;
    $total_count = 0;
    $unmatched_count = 0;
    $skipped_duplicates = 0;
    $unmatched_annotations = [];
    
    echo "Starting annotation processing...\n";

    // Collect all annotations from generator into an array for batch processing
    $allAnnotations = [];
    foreach ($annotations as $annotation) {
        $allAnnotations[] = $annotation;
    }
    $total_count = count($allAnnotations);
    
    echo "Collected $total_count annotations. Starting batch matching...\n";
    flog(LEVEL_INFO, "Starting batch import of $total_count annotations", 'ANNOTATION_IMPORT');
    
    // Update status to show we're starting
    updateImportStatus($pdo, $importId, 'processing', [
        'total_count' => $total_count,
        'imported_count' => 0,
        'unmatched_count' => 0,
        'skipped_duplicates' => 0
    ]);
    
    // Process all annotations in single batch for maximum speed
    // Feature 054: Use page-based matching if annotations have page references
    $startTime = microtime(true);
    echo "Starting batch text matching for $total_count annotations...\n";

    // Check if annotations have page references - use page-based matching if available
    $hasPageRefs = false;
    foreach ($allAnnotations as $annotation) {
        if (isset($annotation['page_ref']) && $annotation['page_ref'] !== null) {
            $hasPageRefs = true;
            break;
        }
    }

    if ($hasPageRefs) {
        echo "Detected page references - using page-based matching (Feature 054)...\n";
        flog(LEVEL_INFO, "Using page-based annotation matching (Feature 054)", 'ANNOTATION_IMPORT');
        $matches = $matcher->findBatchTextMatchesWithPages($allAnnotations, $parser, $file_content);
    } else {
        echo "No page references detected - using standard matching...\n";
        flog(LEVEL_INFO, "Using standard annotation matching (no page references)", 'ANNOTATION_IMPORT');
        $matches = $matcher->findBatchTextMatches($allAnnotations, $parser, $file_content);
    }

    $matchTime = microtime(true) - $startTime;
    echo sprintf("Batch text matching completed in %.2f seconds. Processing results...\n", $matchTime);
    flog(LEVEL_INFO, sprintf("Batch text matching completed in %.2f seconds", $matchTime), 'ANNOTATION_IMPORT');

    // Process matched results
    $lastStatusUpdate = time();

    foreach ($allAnnotations as $index => $annotation) {
        $annotationNum = $index + 1;
        
        // Progress logging every 10 annotations for better visibility
        if ($annotationNum % 10 == 0) {
            echo "Processing annotation $annotationNum/$total_count... (imported: $imported_count, unmatched: $unmatched_count, skipped: $skipped_duplicates)\n";
        }
        
        // Update database status every 30 seconds (batch is much faster, so less frequent updates needed)
        if (time() - $lastStatusUpdate > 30) {
            $progressData = [
                'total_count' => $total_count,
                'imported_count' => $imported_count,
                'unmatched_count' => $unmatched_count,
                'skipped_duplicates' => $skipped_duplicates
            ];
            updateImportStatus($pdo, $importId, 'processing', $progressData);
            $lastStatusUpdate = time();
        }
        
        try {
            // ROBUST MATCHING LOGIC from debugging - handle key mismatches
            $match = null;
            $matchStrategy = '';

            // Strategy 1: Use annotation ID if available
            if (isset($annotation['id']) && isset($matches[$annotation['id']])) {
                $match = $matches[$annotation['id']];
                $matchStrategy = 'id';
            }
            // Strategy 2: Use array index
            elseif (isset($matches[$index])) {
                $match = $matches[$index];
                $matchStrategy = 'index';
            }
            // Strategy 3: Text-based matching for edge cases (last resort)
            elseif (isset($annotation['highlighted_text'])) {
                $searchText = substr($annotation['highlighted_text'], 0, 50);
                foreach ($matches as $matchId => $matchResult) {
                    if ($matchResult && isset($matchResult['normalized_text'])) {
                        if (strpos($matchResult['normalized_text'], $searchText) !== false ||
                            strpos($searchText, substr($matchResult['normalized_text'], 0, 50)) !== false) {
                            $match = $matchResult;
                            $matchStrategy = 'text-' . $matchId;
                            break;
                        }
                    }
                }
            }

            if ($match && $match['confidence'] >= 0.8) {
                // Check if this highlight already exists (use original text for storage)
                // Feature 054: Pass page_ref to enable page-based duplicate detection
                $pageRef = $annotation['page_ref'] ?? null;
                if (isHighlightDuplicate($pdo, $user_id, $book_id, $match, $annotation['highlighted_text'], $pageRef)) {
                    $skipped_duplicates++;
                    $logText = substr($annotation['highlighted_text'], 0, 60);
                    $pageInfo = $pageRef ? " (page $pageRef)" : "";
                    echo "  Annotation $annotationNum: DUPLICATE - Chapter {$match['chapter_number']}, pos {$match['character_start']}-{$match['character_end']}{$pageInfo}, text: '$logText...'\n";
                    flog(LEVEL_DEBUG, "Duplicate skipped - Annotation $annotationNum: Chapter {$match['chapter_number']}, pos {$match['character_start']}-{$match['character_end']}{$pageInfo}, text: '$logText...'", 'ANNOTATION_IMPORT');
                    continue;
                }
                $created_at = isset($annotation['date']) ? 
                    date('Y-m-d H:i:s', strtotime($annotation['date'])) : 
                    date('Y-m-d H:i:s');
                
                $highlightId = null;
                
                // Step 1: Create highlight if we have highlighted text
                if (!empty($annotation['highlighted_text'])) {
                    // Use the color from the annotation, default to 'yellow' if not set
                    $highlight_color = $annotation['color'] ?? 'yellow';

                    // Feature 054: Store page_number for page-based duplicate detection
                    $highlightStmt = $pdo->prepare("
                        INSERT INTO highlights (
                            user_id, book_id, chapter_number,
                            selected_text, highlight_color,
                            character_start, character_end, page_number, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");


                    $highlightStmt->execute([
                        $user_id,
                        $book_id,
                        $match['chapter_number'],
                        $match['normalized_text'],
                        $highlight_color,
                        $match['character_start'],
                        $match['character_end'],
                        $pageRef,
                        $created_at
                    ]);

                    $highlightId = $pdo->lastInsertId();
                }
                
                // Step 2: Create note and link to highlight if exists
                $noteStmt = $pdo->prepare("
                    INSERT INTO user_notes (
                        user_id, book_id, highlight_id, chapter_number, 
                        note_type, note_text, created_at
                    ) VALUES (?, ?, ?, ?, 'highlight', ?, ?)
                ");
                
                $noteStmt->execute([
                    $user_id,
                    $book_id,
                    $highlightId,
                    $match['chapter_number'],
                    $annotation['note_text'] ?? '',
                    $created_at
                ]);

                $imported_count++;
                if ($annotationNum <= 10) {
                    echo "  Annotation $annotationNum: SUCCESS - imported to chapter {$match['chapter_number']}\n";
                }
            } else {
                $unmatched_count++;
                echo "  Annotation $annotationNum: UNMATCHED - Full text: '" . $annotation['highlighted_text'] . "'\n";
                $unmatched_annotations[] = [
                    'text' => $annotation['highlighted_text'],
                    'note' => $annotation['note_text'] ?? '',
                    'confidence' => $match ? $match['confidence'] : 0
                ];
            }
        } catch (Exception $e) {
            flog(LEVEL_WARNING, 'Failed to import annotation: ' . $e->getMessage(), 'ANNOTATION_IMPORT');
            if ($annotationNum <= 10) {
                echo "  Annotation $annotationNum: ERROR - " . $e->getMessage() . "\n";
            }
            $unmatched_count++;
        }
    }

    echo "Annotation processing completed!\n";
    echo "Final results: $imported_count imported, $unmatched_count unmatched, $skipped_duplicates duplicates\n";

    return [
        'total_count' => $total_count,
        'imported_count' => $imported_count,
        'unmatched_count' => $unmatched_count,
        'skipped_duplicates' => $skipped_duplicates,
        'unmatched_annotations' => $unmatched_annotations
    ];
}

/**
 * Check if a highlight with similar characteristics already exists
 * Feature 054: Enhanced with page-based validation to distinguish same text on different pages
 * Enhanced: Added overlap detection to prevent overlapping highlights (keep longest)
 */
function isHighlightDuplicate($pdo, $user_id, $book_id, $match, $selectedText, $pageRef = null) {
    // First check for overlapping highlights (not just exact matches)
    // Overlap formula: start1 < end2 AND start2 < end1
    $overlapCheckSql = "
        SELECT h.id, h.selected_text, h.page_number, h.character_start, h.character_end,
               CHAR_LENGTH(h.selected_text) as text_length
        FROM highlights h
        WHERE h.user_id = ? AND h.book_id = ?
          AND h.chapter_number = ?
          AND h.character_start < ?
          AND h.character_end > ?
        ORDER BY CHAR_LENGTH(h.selected_text) DESC
    ";

    $stmt = $pdo->prepare($overlapCheckSql);
    $stmt->execute([
        $user_id,
        $book_id,
        $match['chapter_number'],
        $match['character_end'],    // Existing start < new end
        $match['character_start']   // Existing end > new start
    ]);

    $overlappingHighlights = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($overlappingHighlights)) {
        $newLength = mb_strlen($selectedText, 'UTF-8');

        foreach ($overlappingHighlights as $existing) {
            $existingLength = $existing['text_length'];

            // Feature 054: Page-based validation - different pages are not duplicates
            if ($pageRef !== null && $existing['page_number'] !== null) {
                if ((int)$pageRef !== (int)$existing['page_number']) {
                    flog(LEVEL_INFO, "Overlapping text on different pages - NOT a duplicate. Existing: page {$existing['page_number']}, New: page {$pageRef}", 'ANNOTATION_IMPORT');
                    echo "    INFO: Overlapping text on different pages (existing: {$existing['page_number']}, new: {$pageRef}) - NOT duplicate\n";
                    continue; // Skip this overlap, check next one
                }
            }

            if ($newLength <= $existingLength) {
                // New highlight is shorter or equal - skip it
                flog(LEVEL_INFO, "Skipped shorter/equal overlapping highlight (length: $newLength) - existing highlight {$existing['id']} is longer (length: $existingLength)", 'ANNOTATION_IMPORT');
                echo "    SKIP: Shorter/equal highlight overlaps with existing highlight {$existing['id']} (new: $newLength chars, existing: $existingLength chars)\n";
                return true; // Mark as duplicate to skip import
            } else {
                // New highlight is longer - delete the existing shorter one
                $deleteStmt = $pdo->prepare("DELETE FROM highlights WHERE id = ?");
                $deleteStmt->execute([$existing['id']]);

                flog(LEVEL_INFO, "Deleted shorter overlapping highlight {$existing['id']} (length: $existingLength) to import longer one (length: $newLength)", 'ANNOTATION_IMPORT');
                echo "    REPLACED: Deleted shorter highlight {$existing['id']} ($existingLength chars) with longer one ($newLength chars)\n";
                // Continue checking for other overlaps
            }
        }
    }

    // Then check by exact character position match (most precise)
    $positionCheckSql = "
        SELECT h.id, h.selected_text, h.page_number
        FROM highlights h
        WHERE h.user_id = ? AND h.book_id = ?
          AND h.chapter_number = ?
          AND h.character_start = ?
          AND h.character_end = ?
        LIMIT 1
    ";

    $stmt = $pdo->prepare($positionCheckSql);
    $stmt->execute([
        $user_id,
        $book_id,
        $match['chapter_number'],
        $match['character_start'],
        $match['character_end']
    ]);

    $existingHighlight = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existingHighlight) {
        // Check if the text is actually the same
        $existingText = trim(preg_replace('/\s+/', ' ', mb_strtolower($existingHighlight['selected_text'], 'UTF-8')));
        $newText = trim(preg_replace('/\s+/', ' ', mb_strtolower($selectedText, 'UTF-8')));

        if ($existingText !== $newText) {
            // FALSE POSITIVE: Same position but different text!
            flog(LEVEL_WARNING, "Position collision detected - same position, different text! Chapter {$match['chapter_number']}, pos {$match['character_start']}-{$match['character_end']}", 'ANNOTATION_IMPORT');
            flog(LEVEL_WARNING, "  Existing: " . mb_substr($existingText, 0, 80, 'UTF-8'), 'ANNOTATION_IMPORT');
            flog(LEVEL_WARNING, "  New:      " . mb_substr($newText, 0, 80, 'UTF-8'), 'ANNOTATION_IMPORT');
            echo "    WARNING: Position collision - different texts matched to same position!\n";
            echo "      Existing: " . mb_substr($existingText, 0, 60) . "...\n";
            echo "      New:      " . mb_substr($newText, 0, 60) . "...\n";
            return false; // NOT a duplicate, it's a position collision
        }

        // Feature 054: Page-based validation
        // If both annotations have page references, check if they're on different pages
        if ($pageRef !== null && $existingHighlight['page_number'] !== null) {
            if ((int)$pageRef !== (int)$existingHighlight['page_number']) {
                flog(LEVEL_INFO, "Same text on different pages - NOT a duplicate. Existing: page {$existingHighlight['page_number']}, New: page {$pageRef}", 'ANNOTATION_IMPORT');
                echo "    INFO: Same text on different pages (existing: {$existingHighlight['page_number']}, new: {$pageRef}) - NOT duplicate\n";
                return false; // NOT a duplicate - different page locations
            }
        }

        flog(LEVEL_DEBUG, "Duplicate found by position: chapter {$match['chapter_number']}, pos {$match['character_start']}-{$match['character_end']}", 'ANNOTATION_IMPORT');
        return true;
    }

    // Secondary check by text content and chapter (for cases where positions might vary slightly)
    $normalizedSearchText = trim(preg_replace('/\s+/', ' ', mb_strtolower($selectedText, 'UTF-8')));

    $textCheckSql = "
        SELECT h.id, h.selected_text, h.character_start, h.character_end, h.page_number
        FROM highlights h
        WHERE h.user_id = ? AND h.book_id = ?
          AND h.chapter_number = ?
          AND LOWER(TRIM(REGEXP_REPLACE(h.selected_text, '[[:space:]]+', ' '))) = ?
        LIMIT 1
    ";

    $stmt = $pdo->prepare($textCheckSql);
    $stmt->execute([
        $user_id,
        $book_id,
        $match['chapter_number'],
        $normalizedSearchText
    ]);

    $existingTextMatch = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($existingTextMatch) {
        // Feature 054: Page-based validation for text matches too
        if ($pageRef !== null && $existingTextMatch['page_number'] !== null) {
            if ((int)$pageRef !== (int)$existingTextMatch['page_number']) {
                flog(LEVEL_INFO, "Same text on different pages (text match) - NOT a duplicate. Existing: page {$existingTextMatch['page_number']}, New: page {$pageRef}", 'ANNOTATION_IMPORT');
                echo "    INFO: Same text on different pages (existing: {$existingTextMatch['page_number']}, new: {$pageRef}) - NOT duplicate\n";
                return false; // NOT a duplicate - different page locations
            }
        }

        flog(LEVEL_DEBUG, "Duplicate found by text: chapter {$match['chapter_number']}, text: " . mb_substr($normalizedSearchText, 0, 50, 'UTF-8') . "...", 'ANNOTATION_IMPORT');
        return true;
    }

    return false;
}

flog(LEVEL_INFO, "Annotation import script completed", 'ANNOTATION_IMPORT');
?>