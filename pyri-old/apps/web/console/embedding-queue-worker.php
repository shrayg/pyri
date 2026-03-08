<?php
/**
 * Embedding Queue Worker - Processes book embedding generation jobs for Chat Microservice
 * Run this script via cron job to process queued embedding jobs periodically
 *
 * Usage: php console/embedding-queue-worker.php [--max-jobs=10] [--max-time=3600]
 *
 * @phpstan-type HighlightData array{id: int, user_id: int, book_id: int, content: string, chapter_number: int, context_before: string, context_after: string, note: string, created_at: string, updated_at: string}
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/db.inc.php';
require_once __DIR__ . '/../api/shared/logging.inc.php';
require_once __DIR__ . '/../api/shared/retry_helpers.php';
require_once __DIR__ . '/../api/shared/error_classifier.php';
require_once __DIR__ . '/../components/HighlightsProcessing.php'; // Shared highlight processing
require_once __DIR__ . '/../components/QueueMetrics.php'; // Metrics collection

use n0nag0n\Job_Queue;

// Parse command line arguments
$options = getopt('', ['max-jobs:', 'max-time:', 'test-import-id:', 'test-book-id:', 'skip-microservice', 'help']);

if (isset($options['help'])) {
    echo "Embedding Queue Worker\n";
    echo "Usage: php embedding-queue-worker.php [options]\n";
    echo "Options:\n";
    echo "  --max-jobs=NUMBER      Maximum number of jobs to process (default: 100)\n";
    echo "  --max-time=SECONDS     Maximum time to run in seconds (default: unlimited)\n";
    echo "  --test-import-id=ID    Test mode: Process specific import ID regardless of status\n";
    echo "  --test-book-id=ID      Test mode: Process embedding for specific book ID\n";
    echo "  --skip-microservice    Skip sending to microservice (for testing)\n";
    echo "  --help                 Show this help message\n";
    exit(0);
}

$maxJobs = isset($options['max-jobs']) ? (int)$options['max-jobs'] : 100;
$maxTime = isset($options['max-time']) ? (int)$options['max-time'] : null;
$testImportId = isset($options['test-import-id']) ? (int)$options['test-import-id'] : null;
$testBookId = isset($options['test-book-id']) ? (int)$options['test-book-id'] : null;
$skipMicroservice = isset($options['skip-microservice']);
$verbose = true; // Enable verbose output by default

// Make skipMicroservice globally accessible for processBatchHighlightImportJob
$GLOBALS['skipMicroservice'] = $skipMicroservice;

if ($verbose) {
    echo "Embedding Queue Worker starting...\n";
    if ($testImportId) {
        echo "TEST MODE: Processing import ID {$testImportId} regardless of status\n";
    }
    echo "Max jobs to process: {$maxJobs}\n";
    if ($maxTime) {
        echo "Max time to run: {$maxTime} seconds\n";
    }
}

try {
    // Initialize PDO connection
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASSWORD,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
        ]
    );

    // Initialize metrics collection
    $queueMetrics = new QueueMetrics($pdo);

    // Initialize job queue
    $jobQueue = new Job_Queue('mysql', [
        'mysql' => [
            'table_name' => 'job_queue_jobs',
            'use_compression' => false // Must match the setting used when queuing jobs
        ]
    ]);

    $jobQueue->addQueueConnection($pdo);

    // Watch highlight_processing pipeline (unified pipeline for all job types)
    // Note: All jobs (embedding, highlights, batch imports, deletes) use highlight_processing pipeline
    // Watching multiple pipelines with watchPipeline() doesn't work as expected
    $jobQueue->watchPipeline('highlight_processing');

    // TEST MODE: If test book ID is specified, process embedding for that book
    if ($testBookId) {
        echo "\n=== TEST MODE ACTIVE (Book Embedding) ===\n";
        echo "Creating test job for book ID: {$testBookId}\n";

        // Create a test job payload for book embedding
        $testPayload = [
            'job_type' => 'microservice_embedding',
            'book_id' => $testBookId,
            'retry_count' => 0,
            'max_retries' => 3
        ];

        echo "\nProcessing test job with payload:\n";
        echo json_encode($testPayload, JSON_PRETTY_PRINT) . "\n\n";

        // Process the test job directly
        $result = processEmbeddingGenerationJob($testPayload, true);

        echo "\n=== TEST JOB RESULT ===\n";
        echo "Success: " . ($result['success'] ? 'YES' : 'NO') . "\n";
        if ($result['success']) {
            echo "Chapters processed: " . ($result['chapters_processed'] ?? 0) . "\n";
        } else {
            echo "Error: " . $result['error'] . "\n";
        }
        echo "=======================\n\n";

        // Exit after processing test job
        exit($result['success'] ? 0 : 1);
    }

    // TEST MODE: If test import ID is specified, create and process a test job
    if ($testImportId) {
        echo "\n=== TEST MODE ACTIVE ===\n";
        echo "Creating test job for import ID: {$testImportId}\n";

        // Get import details from database
        $stmt = $pdo->prepare("
            SELECT user_id, book_id, import_status
            FROM annotation_import_status
            WHERE id = ?
        ");
        $stmt->execute([$testImportId]);
        $importData = $stmt->fetch();

        if (!$importData) {
            echo "ERROR: Import ID {$testImportId} not found in database\n";
            exit(1);
        }

        echo "Import details:\n";
        echo "  - User ID: {$importData['user_id']}\n";
        echo "  - Book ID: {$importData['book_id']}\n";
        echo "  - Current Status: {$importData['import_status']}\n";

        // Create a test job payload
        $testPayload = [
            'job_type' => 'batch_highlight_import',
            'import_id' => $testImportId,
            'user_id' => $importData['user_id'],
            'book_id' => $importData['book_id'],
            'retry_count' => 0,
            'max_retries' => 3
        ];

        echo "\nProcessing test job with payload:\n";
        echo json_encode($testPayload, JSON_PRETTY_PRINT) . "\n\n";

        // Process the test job directly
        $result = processBatchHighlightImportJob($testPayload, true);

        echo "\n=== TEST JOB RESULT ===\n";
        echo "Success: " . ($result['success'] ? 'YES' : 'NO') . "\n";
        if ($result['success']) {
            echo "Highlights processed: " . ($result['highlights_count'] ?? 0) . "\n";
        } else {
            echo "Error: " . $result['error'] . "\n";
        }
        echo "=======================\n\n";

        // Exit after processing test job
        exit($result['success'] ? 0 : 1);
    }

    $processedJobs = 0;
    $startTime = microtime(true);

    flog(LEVEL_INFO, "Embedding queue worker started - max jobs: {$maxJobs}", 'queue');

    // Process jobs until max reached, no more jobs, or max time exceeded
    while ($processedJobs < $maxJobs) {
        // Check max time limit
        if ($maxTime && (microtime(true) - $startTime) > $maxTime) {
            if ($verbose) {
                echo "Max time limit reached\n";
            }
            break;
        }

        $job = $jobQueue->getNextJobAndReserve();

        if (empty($job)) {
            if ($verbose) {
                echo "No more jobs available\n";
            }
            break;
        }


        $processedJobs++;
        $jobStartTime = microtime(true);

        if ($verbose) {
            echo "Processing job {$job['id']} ({$processedJobs}/{$maxJobs})\n";
        }

        try {
            $payload = json_decode($job['payload'], true);

            if (!$payload || !isset($payload['job_type'])) {
                throw new Exception('Invalid job payload - missing job_type');
            }

            $jobType = $payload['job_type'];

            // Process job based on type
            switch ($jobType) {
                case 'microservice_embedding':
                    if ($verbose) {
                        echo "  Processing embedding generation job for book {$payload['book_id']}\n";
                    }
                    $result = processEmbeddingGenerationJob($payload, $verbose);
                    break;

                case 'highlight_processing':
                    if ($verbose) {
                        echo "  Processing highlight job for highlight {$payload['highlight_id']}\n";
                    }
                    $result = processHighlightJob($payload, $verbose, $queueMetrics);
                    break;

                case 'batch_highlight_import':
                    if ($verbose) {
                        echo "  Processing batch highlight import for import {$payload['import_id']}\n";
                    }
                    $result = processBatchHighlightImportJob($payload, $verbose);
                    break;

                case 'delete_user_book':
                    if ($verbose) {
                        echo "  Processing delete user book for book {$payload['book_id']}, user {$payload['user_id']}\n";
                    }
                    $result = processDeleteUserBookJob($payload, $verbose);
                    break;

                case 'delete_highlight':
                    if ($verbose) {
                        echo "  Processing delete highlight for highlight {$payload['highlight_id']}\n";
                    }
                    $result = processDeleteHighlightJob($payload, $verbose);
                    break;

                case 'delete_all_highlights':
                    if ($verbose) {
                        echo "  Processing delete all highlights for book {$payload['book_id']}, user {$payload['user_id']}\n";
                    }
                    $result = processDeleteAllHighlightsJob($payload, $verbose);
                    break;

                case 'restore_user_book':
                    if ($verbose) {
                        echo "  Processing restore user book for book {$payload['book_id']}, user {$payload['user_id']}\n";
                    }
                    $result = processRestoreUserBookJob($payload, $verbose);
                    break;

                case 'save_writing_project':
                    if ($verbose) {
                        echo "  Processing save writing project for writing {$payload['writing_id']}, user {$payload['user_id']}\n";
                    }
                    $result = processSaveWritingProjectJob($payload, $verbose);
                    break;

                case 'delete_writing_project':
                    if ($verbose) {
                        echo "  Processing delete writing project for writing {$payload['writing_id']}\n";
                    }
                    $result = processDeleteWritingProjectJob($payload, $verbose);
                    break;

                default:
                    throw new Exception("Invalid job type: {$jobType}");
            }

            if ($result['success']) {
                // Job completed successfully
                $jobQueue->deleteJob($job);

                $jobTime = (microtime(true) - $jobStartTime) * 1000;
                flog(LEVEL_INFO, "Embedding job {$job['id']} completed successfully in " . number_format($jobTime, 2) . "ms", 'queue');

                // Record metrics: job completed
                $priority = getPriorityForJobType($jobType);
                $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'completed', [
                    'processing_time_ms' => (int)$jobTime,
                    'retry_count' => $payload['retry_count'] ?? 0,
                    'max_retries' => $payload['max_retries'] ?? getRetryLimitForPriority($priority)
                ]);

                if ($verbose) {
                    $chaptersProcessed = $result['chapters_processed'] ?? 'unknown';
                    $bookId = $result['book_id'] ?? 'unknown';
                    echo "  ✓ Job completed: {$chaptersProcessed} chapters processed for book {$bookId}\n";
                }

            } else {
                // Job failed - check if it's non-retryable or if max retries exceeded
                $retryCount = $payload['retry_count'] ?? 0;
                $maxRetries = $payload['max_retries'] ?? getRetryLimitForPriority(getPriorityForJobType($jobType));
                $nonRetryable = $result['non_retryable'] ?? false;

                $priority = getPriorityForJobType($jobType);
                $errorClassification = $result['error_classification']['category'] ?? 'unknown';

                if ($nonRetryable) {
                    // Non-retryable error (e.g., 400 validation) - bury immediately
                    $jobQueue->buryJob($job);
                    flog(LEVEL_ERROR, "Embedding job {$job['id']} failed with non-retryable error: {$result['error']}", 'queue');

                    // Record metrics: failed (non-retryable)
                    $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'failed', [
                        'retry_count' => $retryCount,
                        'max_retries' => $maxRetries,
                        'error_classification' => $errorClassification,
                        'error_message' => substr($result['error'] ?? '', 0, 255)
                    ]);
                    $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'buried', [
                        'retry_count' => $retryCount,
                        'max_retries' => $maxRetries
                    ]);

                    if ($verbose) {
                        echo "  ✗ Job failed (non-retryable): {$result['error']}\n";
                    }
                } elseif ($retryCount >= $maxRetries) {
                    // Max retries exceeded - bury job
                    $jobQueue->buryJob($job);
                    flog(LEVEL_ERROR, "Embedding job {$job['id']} permanently failed after {$maxRetries} retries: {$result['error']}", 'queue');

                    // Record metrics: failed and buried
                    $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'failed', [
                        'retry_count' => $retryCount,
                        'max_retries' => $maxRetries,
                        'error_classification' => $errorClassification,
                        'error_message' => substr($result['error'] ?? '', 0, 255)
                    ]);
                    $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'buried', [
                        'retry_count' => $retryCount,
                        'max_retries' => $maxRetries
                    ]);

                    if ($verbose) {
                        echo "  ✗ Job permanently failed after {$maxRetries} retries: {$result['error']}\n";
                    }
                } else {
                    // Delete this job as retry will create a new one
                    $jobQueue->deleteJob($job);

                    // Check if this was a circuit breaker block
                    $circuitOpen = $result['circuit_open'] ?? false;
                    if ($circuitOpen) {
                        // Record metrics: circuit blocked
                        $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'circuit_blocked', [
                            'retry_count' => $retryCount,
                            'max_retries' => $maxRetries,
                            'circuit_breaker_state' => 'open'
                        ]);
                    } else {
                        // Record metrics: retry scheduled
                        $queueMetrics->recordJobEvent($job['id'], $jobType, $priority, 'retried', [
                            'retry_count' => $retryCount + 1,
                            'max_retries' => $maxRetries,
                            'error_classification' => $errorClassification,
                            'error_message' => substr($result['error'] ?? '', 0, 255)
                        ]);
                    }

                    if ($verbose) {
                        echo "  ⚠ Job failed, retry scheduled (attempt " . ($retryCount + 2) . " of " . ($maxRetries + 1) . "): {$result['error']}\n";
                    }
                }
            }

        } catch (Exception $e) {
            // Bury failed jobs
            $jobQueue->buryJob($job);
            flog(LEVEL_ERROR, "Embedding job {$job['id']} failed with exception: " . $e->getMessage(), 'queue');

            if ($verbose) {
                echo "  ✗ Job failed with exception: " . $e->getMessage() . "\n";
            }
        }
    }

    $totalTime = (microtime(true) - $startTime) * 1000;
    flog(LEVEL_INFO, "Embedding queue worker completed - processed {$processedJobs} jobs in " . number_format($totalTime, 2) . "ms", 'queue');

    if ($verbose) {
        echo "Embedding queue worker completed\n";
        echo "Jobs processed: {$processedJobs}\n";
        echo "Total time: " . number_format($totalTime, 2) . "ms\n";
    }

    exit(0);

} catch (Exception $e) {
    flog(LEVEL_FATAL, "Embedding queue worker failed: " . $e->getMessage(), 'queue');
    if ($verbose) {
        echo "FATAL ERROR: " . $e->getMessage() . "\n";
    }
    exit(1);
}

// processHighlightJob() and extractHighlightContext() are now defined in:
// components/HighlightsProcessing.php (loaded at top of file)

/**
 * Process an embedding generation job for the Chat Microservice
 */
function processEmbeddingGenerationJob($payload, $verbose = false) {
    try {
        // Extract job data
        $bookId = $payload['book_id'];
        $retryCount = $payload['retry_count'] ?? 0;
        $maxRetries = $payload['max_retries'] ?? 3;

        if ($verbose) {
            echo "    Processing embedding generation for book {$bookId} (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing embedding generation job for book {$bookId}, retry {$retryCount}/{$maxRetries}", 'embedding');

        // Check circuit breaker before making microservice call
        global $pdo, $queueMetrics;
        require_once __DIR__ . '/../components/CircuitBreaker.php';
        $circuitBreaker = new CircuitBreaker($pdo, 'chat_microservice', null, null, null, $queueMetrics);

        if (!$circuitBreaker->isCallAllowed()) {
            // Circuit is open - don't make the call
            flog(LEVEL_WARNING, "Circuit breaker OPEN for book {$bookId} - skipping microservice call", 'embedding');

            if ($verbose) {
                echo "    ⚠ Circuit breaker OPEN - microservice unavailable, job will be retried\n";
            }

            // Return failure but DON'T increment retry count (circuit issue, not job issue)
            return [
                'success' => false,
                'error' => 'Circuit breaker open - chat microservice temporarily unavailable',
                'circuit_open' => true,
                'retry_count' => $retryCount, // Don't increment
                'max_retries' => $maxRetries
            ];
        }

        // Load BookContentParser to fetch and send book data
        require_once __DIR__ . '/../components/BookContentParser.php';
        global $pdo;
        $parser = new BookContentParser($pdo);

        // Check if book is parsed first
        if (!$parser->isBookParsed($bookId)) {
            throw new Exception("Book {$bookId} must be parsed before generating embeddings");
        }

        // Get book info directly from database
        global $pdo;
        $stmt = $pdo->prepare("SELECT id, title, author, description, uploaded_by FROM books WHERE id = ?");
        $stmt->execute([$bookId]);
        $bookInfo = $stmt->fetch();

        if (!$bookInfo) {
            throw new Exception("Book {$bookId} not found in database");
        }

        // Get all chapters for this book
        $stmt = $pdo->prepare("
            SELECT chapter_number, chapter_title, content_text
            FROM book_content
            WHERE book_id = ? AND content_type = 'chapter'
            ORDER BY chapter_number ASC
        ");
        $stmt->execute([$bookId]);
        $chapters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($chapters)) {
            throw new Exception("No chapters found for book ID: {$bookId}");
        }

        // Convert database chapters to API format
        $apiChapters = [];
        foreach ($chapters as $chapter) {
            $apiChapters[] = [
                'chapter_number' => $chapter['chapter_number'],
                'chapter_title' => $chapter['chapter_title'],
                'content' => $chapter['content_text']
            ];
        }

        // Build table of contents from chapters
        $tocItems = [];
        foreach ($chapters as $chapter) {
            $tocItems[] = [
                'title' => $chapter['chapter_title'] ?? 'Chapter ' . $chapter['chapter_number'],
                'order_index' => $chapter['chapter_number'],
                'children' => []
            ];
        }

        // Send to microservice with TOC
        if (!empty($GLOBALS['skipMicroservice'])) {
            if ($verbose) {
                echo "    SKIPPING microservice call (--skip-microservice flag set)\n";
                echo "    Would have sent " . count($apiChapters) . " chapters to microservice\n";
            }
            flog(LEVEL_INFO, "SKIPPED sending to microservice for book {$bookId} (test mode)", 'embedding');
        } else {
            if ($verbose) {
                echo "    Sending " . count($apiChapters) . " chapters to microservice...\n";
            }
            $parser->sendBookToMicroservice($bookId, $apiChapters, $tocItems);

            // Record successful call to circuit breaker
            $circuitBreaker->recordSuccess();

            if ($verbose) {
                echo "    Successfully sent book data to microservice\n";
            }
        }

        flog(LEVEL_INFO, "Embedding generation job completed for book {$bookId}", 'embedding');

        return [
            'success' => true,
            'book_id' => $bookId,
            'chapters_processed' => count($chapters)
        ];

    } catch (Exception $e) {
        // Classify the error to determine retry strategy
        $classification = ErrorClassifier::classify($e);

        $logLevel = $classification['should_retry'] ? LEVEL_ERROR : LEVEL_WARNING;
        flog($logLevel, "Embedding generation job failed for book {$bookId}: " . $classification['reason'] . " - " . ErrorClassifier::formatForLog($classification), 'embedding');
        flog(LEVEL_DEBUG, "Full error: " . $e->getMessage(), 'embedding');

        // Record failure in circuit breaker if it affects circuit state
        if ($classification['affects_circuit']) {
            if (isset($circuitBreaker)) {
                $circuitBreaker->recordFailure($e->getMessage());
            }
        }

        // Check if error is retryable
        if (!$classification['should_retry']) {
            // Non-retryable error (e.g., 400 validation error) - don't retry
            flog(LEVEL_ERROR, "Non-retryable error for book {$bookId} - marking as permanently failed: {$classification['reason']}", 'embedding');

            return [
                'success' => false,
                'error' => $classification['reason'],
                'non_retryable' => true,
                'retry_count' => $retryCount,
                'max_retries' => $maxRetries
            ];
        }

        // Check if we should retry
        if ($retryCount < $maxRetries) {
            // Queue a retry job
            require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
            $queue = new BackgroundJobQueue();
            $newJobId = $queue->retryFailedEmbeddingJob($payload['job_id'] ?? 0, $bookId, $e->getMessage());

            if ($newJobId) {
                flog(LEVEL_INFO, "Queued retry job {$newJobId} for book {$bookId} with backoff multiplier {$classification['backoff_multiplier']}x", 'embedding');
            }
        } else {
            flog(LEVEL_ERROR, "Max retries exceeded for book {$bookId} - permanently failed", 'embedding');
        }

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'error_classification' => $classification,
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process a batch highlight import job - send all imported highlights to AI service
 */
function processBatchHighlightImportJob($payload, $verbose = false) {
    $importId = $payload["import_id"];
    $userId = $payload["user_id"];
    $bookId = $payload["book_id"];
    $retryCount = $payload["retry_count"] ?? 0;
    $maxRetries = $payload["max_retries"] ?? 3;

    try {
        global $pdo;

        $importIdDisplay = $importId === null ? 'null (reparse)' : (is_array($importId) ? json_encode($importId) : $importId);
        flog(LEVEL_INFO, "Processing batch highlight import for import {$importIdDisplay}, user {$userId}, book {$bookId} (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")", "highlights");

        if ($verbose) {
            echo "    Querying highlights for import ID {$importIdDisplay}...\n";
        }

        // Get all highlights for the user/book
        if ($importId === null) {
            $stmt = $pdo->prepare("
                SELECT DISTINCT
                    h.id,
                    h.user_id,
                    h.book_id,
                    h.selected_text as content,
                    h.chapter_number,
                    COALESCE(h.before_text, \"\") as context_before,
                    COALESCE(h.after_text, \"\") as context_after,
                    COALESCE(un.note_text, \"\") as note,
                    h.created_at,
                    h.updated_at
                FROM highlights h
                LEFT JOIN user_notes un ON un.highlight_id = h.id
                WHERE h.user_id = ? AND h.book_id = ?
                ORDER BY h.id
            ");
            $stmt->execute([$userId, $bookId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT DISTINCT
                    h.id,
                    h.user_id,
                    h.book_id,
                    h.selected_text as content,
                    h.chapter_number,
                    COALESCE(h.before_text, \"\") as context_before,
                    COALESCE(h.after_text, \"\") as context_after,
                    COALESCE(un.note_text, \"\") as note,
                    h.created_at,
                    h.updated_at
                FROM highlights h
                LEFT JOIN user_notes un ON un.highlight_id = h.id
                INNER JOIN annotation_import_status ais ON ais.id = ?
                WHERE h.user_id = ais.user_id AND h.book_id = ais.book_id
                ORDER BY h.id
            ");
            $stmt->execute([$importId]);
        }
        $highlights = $stmt->fetchAll();

        if ($verbose) {
            echo "    Found " . count($highlights) . " highlights to process\n";
        }

        if (empty($highlights)) {
            $message = $importId === null
                ? "No highlights found for user {$userId}, book {$bookId} (reparse operation)"
                : "No new highlights found for batch import {$importIdDisplay} - highlights may have already been processed individually";
            flog(LEVEL_INFO, $message, "highlights");
            return [
                "success" => true,
                "message" => "No highlights to import",
                "chapters_processed" => 0,
                "book_id" => $bookId
            ];
        }

        // Extract context for highlights that do not have it
        if ($verbose) {
            echo "    Extracting context for highlights without it...\n";
        }
        $contextExtracted = 0;
        foreach ($highlights as &$highlight) {
            if (empty($highlight["context_before"]) || empty($highlight["context_after"])) {
                $context = extractHighlightContext($highlight["id"]);
                if ($context) {
                    $highlight["context_before"] = $context["before"];
                    $highlight["context_after"] = $context["after"];
                    $contextExtracted++;
                }
            }
        }
        if ($verbose && $contextExtracted > 0) {
            echo "    Extracted context for {$contextExtracted} highlights\n";
        }

        // Check circuit breaker before sending to AI service
        global $queueMetrics;
        require_once __DIR__ . '/../components/CircuitBreaker.php';
        $circuitBreaker = new CircuitBreaker($pdo, 'chat_microservice', null, null, null, $queueMetrics);

        if (!$circuitBreaker->isCallAllowed()) {
            flog(LEVEL_WARNING, "Circuit breaker open - skipping batch highlight import for import {$importIdDisplay} (will retry when service recovers)", 'circuit_breaker');
            return [
                "success" => false,
                "error" => "Circuit breaker open - AI service temporarily unavailable",
                "circuit_open" => true,
                "retry_count" => $retryCount,
                "max_retries" => $maxRetries
            ];
        }

        // Send each highlight to AI service via direct HTTP
        $processedCount = 0;

        if (!empty($GLOBALS['skipMicroservice'])) {
            if ($verbose) {
                echo "    SKIPPING AI service call (--skip-microservice flag set)\n";
                echo "    Would have sent " . count($highlights) . " highlights to " . DSPY_SERVICE_URL . "\n";
            }
            $processedCount = count($highlights);
        } else {
            if ($verbose) {
                echo "    Sending " . count($highlights) . " highlights to AI service at " . DSPY_SERVICE_URL . "...\n";
            }

            $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/highlight';

            foreach ($highlights as $highlight) {
                $highlightPayload = [
                    'highlight_id' => (int)$highlight['id'],
                    'book_id' => (int)$highlight['book_id'],
                    'text' => $highlight['content'],
                    'context' => trim(($highlight['context_before'] ?? '') . ' ' . ($highlight['context_after'] ?? ''))
                ];

                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => json_encode($highlightPayload),
                    CURLOPT_HTTPHEADER => [
                        'Content-Type: application/json',
                        'Accept: application/json',
                    ],
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_CONNECTTIMEOUT => 5,
                ]);

                $response = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $curlError = curl_error($ch);
                curl_close($ch);

                if ($curlError) {
                    throw new Exception("Curl error sending highlight {$highlight['id']} to AI service: $curlError");
                }

                if ($httpCode >= 400) {
                    $responseBody = json_decode($response, true);
                    $errorMsg = $responseBody['detail'] ?? $response;
                    throw new Exception("AI service returned HTTP $httpCode for highlight {$highlight['id']}: $errorMsg");
                }

                $processedCount++;
            }

            $circuitBreaker->recordSuccess();

            if ($verbose) {
                echo "    Successfully sent highlights to AI service\n";
            }
        }

        flog(LEVEL_INFO, "Batch highlight import completed for import " . (is_array($importId) ? json_encode($importId) : $importId) . ": {$processedCount} highlights processed", "highlights");

        return [
            "success" => true,
            "import_id" => $importId,
            "highlights_count" => $processedCount,
            "chapters_processed" => $processedCount,
            "book_id" => $bookId
        ];

    } catch (Exception $e) {
        $classification = ErrorClassifier::classify($e);

        if ($classification['affects_circuit']) {
            if (isset($circuitBreaker)) {
                $circuitBreaker->recordFailure($e->getMessage());
            }
        }

        $logLevel = $classification['should_retry'] ? LEVEL_ERROR : LEVEL_WARNING;
        flog($logLevel, "Batch highlight import failed for import " . (is_array($importId) ? json_encode($importId) : $importId) . ": " . $classification['reason'] . " - " . ErrorClassifier::formatForLog($classification), "highlights");
        flog(LEVEL_DEBUG, "Full error: " . $e->getMessage(), "highlights");

        if (!$classification['should_retry']) {
            flog(LEVEL_ERROR, "Non-retryable error for import " . (is_array($importId) ? json_encode($importId) : $importId) . " - marking as permanently failed: {$classification['reason']}", "highlights");
            return [
                "success" => false,
                "error" => $classification['reason'],
                "non_retryable" => true,
                "retry_count" => $retryCount,
                "max_retries" => $maxRetries
            ];
        }

        flog(LEVEL_WARNING, "Batch highlight import will be retried by main worker, attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1), "highlights");

        return [
            "success" => false,
            "error" => $e->getMessage(),
            "error_classification" => $classification,
            "retry_count" => $retryCount,
            "max_retries" => $maxRetries
        ];
    }
}

/**
 * Process a delete user book job - remove book embeddings from AI service
 */
function processDeleteUserBookJob($payload, $verbose = false) {
    $bookId = $payload['book_id'];
    $userId = $payload['user_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Deleting book {$bookId} for user {$userId} from AI service (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing delete user book job for book {$bookId}, user {$userId}, retry {$retryCount}/{$maxRetries}", 'embedding');

        if (!empty($GLOBALS['skipMicroservice'])) {
            if ($verbose) {
                echo "    SKIPPING AI service call (--skip-microservice flag set)\n";
            }
        } else {
            $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/book/' . (int)$bookId;

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                throw new Exception("Curl error deleting book {$bookId}: $curlError");
            }

            if ($httpCode >= 400 && $httpCode !== 404) {
                $responseBody = json_decode($response, true);
                $errorMsg = $responseBody['detail'] ?? $response;
                throw new Exception("AI service returned HTTP $httpCode for delete book {$bookId}: $errorMsg");
            }

            if ($verbose) {
                echo "    Successfully deleted book from AI service\n";
            }
        }

        flog(LEVEL_INFO, "Delete user book job completed for book {$bookId}, user {$userId}", 'embedding');

        return [
            'success' => true,
            'book_id' => $bookId,
            'user_id' => $userId
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Delete user book job failed for book {$bookId}, user {$userId}: " . $e->getMessage(), 'embedding');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process a delete highlight job - remove specific highlight embedding from AI service
 */
function processDeleteHighlightJob($payload, $verbose = false) {
    $highlightId = $payload['highlight_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Deleting highlight {$highlightId} from AI service (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing delete highlight job for highlight {$highlightId}, retry {$retryCount}/{$maxRetries}", 'highlights');

        if (!empty($GLOBALS['skipMicroservice'])) {
            if ($verbose) {
                echo "    SKIPPING AI service call (--skip-microservice flag set)\n";
            }
        } else {
            $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/highlight/' . (int)$highlightId;

            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => 'DELETE',
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                throw new Exception("Curl error deleting highlight {$highlightId}: $curlError");
            }

            if ($httpCode >= 400 && $httpCode !== 404) {
                $responseBody = json_decode($response, true);
                $errorMsg = $responseBody['detail'] ?? $response;
                throw new Exception("AI service returned HTTP $httpCode for delete highlight {$highlightId}: $errorMsg");
            }

            if ($verbose) {
                echo "    Successfully deleted highlight from AI service\n";
            }
        }

        flog(LEVEL_INFO, "Delete highlight job completed for highlight {$highlightId}", 'highlights');

        return [
            'success' => true,
            'highlight_id' => $highlightId
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Delete highlight job failed for highlight {$highlightId}: " . $e->getMessage(), 'highlights');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process a delete all highlights job - remove all highlights for user/book from AI service
 */
function processDeleteAllHighlightsJob($payload, $verbose = false) {
    $bookId = $payload['book_id'];
    $userId = $payload['user_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Deleting all highlights for book {$bookId}, user {$userId} from AI service (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing delete all highlights job for book {$bookId}, user {$userId}, retry {$retryCount}/{$maxRetries}", 'highlights');

        // Note: This functionality may need to be implemented in AI service
        // For now, we'll delete highlights individually by querying them from the database
        if (!empty($GLOBALS['skipMicroservice'])) {
            if ($verbose) {
                echo "    SKIPPING AI service call (--skip-microservice flag set)\n";
            }
        } else {
            // Get all highlight IDs for this user/book
            global $pdo;
            $stmt = $pdo->prepare("SELECT id FROM highlights WHERE user_id = ? AND book_id = ?");
            $stmt->execute([$userId, $bookId]);
            $highlightIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            // Delete each highlight from AI service
            $deletedCount = 0;
            foreach ($highlightIds as $highlightId) {
                $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/highlight/' . (int)$highlightId;

                $ch = curl_init();
                curl_setopt_array($ch, [
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_CUSTOMREQUEST => 'DELETE',
                    CURLOPT_HTTPHEADER => ['Accept: application/json'],
                    CURLOPT_TIMEOUT => 30,
                    CURLOPT_CONNECTTIMEOUT => 5,
                ]);

                curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode >= 200 && $httpCode < 300 || $httpCode === 404) {
                    $deletedCount++;
                }
            }

            if ($verbose) {
                echo "    Successfully deleted {$deletedCount} highlights from AI service\n";
            }
        }

        flog(LEVEL_INFO, "Delete all highlights job completed for book {$bookId}, user {$userId}", 'highlights');

        return [
            'success' => true,
            'book_id' => $bookId,
            'user_id' => $userId,
            'response' => 'OK'
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Delete all highlights job failed for book {$bookId}, user {$userId}: " . $e->getMessage(), 'highlights');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process a restore user book job - restore book to user's library
 * Note: Restore operation deprecated - no AI service equivalent needed
 */
function processRestoreUserBookJob($payload, $verbose = false) {
    $bookId = $payload['book_id'];
    $userId = $payload['user_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Restore user book job for book {$bookId}, user {$userId} (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing restore user book job for book {$bookId}, user {$userId}, retry {$retryCount}/{$maxRetries}", 'embedding');

        // Restore operation deprecated - pyri-chat no longer exists
        // Book embeddings are re-generated on demand if needed
        if ($verbose) {
            echo "    Restore operation skipped (pyri-chat deprecated)\n";
        }

        flog(LEVEL_INFO, "Restore user book job completed for book {$bookId}, user {$userId}", 'embedding');

        return [
            'success' => true,
            'book_id' => $bookId,
            'user_id' => $userId,
            'response' => 'SKIPPED - pyri-chat deprecated'
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Restore user book job failed for book {$bookId}, user {$userId}: " . $e->getMessage(), 'embedding');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process save writing project job
 * Sends writing project data to Chat Microservice for embedding generation
 *
 * @param array $payload Job payload containing writing_id, user_id, content, content_plain
 * @param bool $verbose Verbose logging flag
 * @return array Result with success status and metadata
 */
function processSaveWritingProjectJob($payload, $verbose = false) {
    $writingId = $payload['writing_id'];
    $userId = $payload['user_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Saving writing project {$writingId} for user {$userId} to microservice (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing save writing project job for writing {$writingId}, user {$userId}, retry {$retryCount}/{$maxRetries}", 'embedding');

        // Writing project sync removed - pyri-chat is deprecated
        // TODO: Implement direct embedding generation for writing projects if needed
        $response = "SKIPPED - pyri-chat sync removed";
        if ($verbose) {
            echo "    Writing project sync skipped (pyri-chat deprecated)\n";
        }

        flog(LEVEL_INFO, "Save writing project job completed for writing {$writingId}, user {$userId}", 'embedding');

        return [
            'success' => true,
            'writing_id' => $writingId,
            'user_id' => $userId,
            'response' => $response
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Save writing project job failed for writing {$writingId}, user {$userId}: " . $e->getMessage(), 'embedding');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}

/**
 * Process delete writing project job
 * Note: Writing project sync deprecated - pyri-chat no longer exists
 *
 * @param array $payload Job payload containing writing_id
 * @param bool $verbose Verbose logging flag
 * @return array Result with success status and metadata
 */
function processDeleteWritingProjectJob($payload, $verbose = false) {
    $writingId = $payload['writing_id'];
    $retryCount = $payload['retry_count'] ?? 0;
    $maxRetries = $payload['max_retries'] ?? 3;

    try {
        if ($verbose) {
            echo "    Delete writing project {$writingId} (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing delete writing project job for writing {$writingId}, retry {$retryCount}/{$maxRetries}", 'embedding');

        // Writing project sync removed - pyri-chat is deprecated
        if ($verbose) {
            echo "    Writing project deletion skipped (pyri-chat deprecated)\n";
        }

        flog(LEVEL_INFO, "Delete writing project job completed for writing {$writingId}", 'embedding');

        return [
            'success' => true,
            'writing_id' => $writingId,
            'response' => 'SKIPPED - pyri-chat deprecated'
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Delete writing project job failed for writing {$writingId}: " . $e->getMessage(), 'embedding');

        return [
            'success' => false,
            'error' => $e->getMessage(),
            'retry_count' => $retryCount,
            'max_retries' => $maxRetries
        ];
    }
}
