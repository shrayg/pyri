<?php
/**
 * Highlights Processing Component
 *
 * Handles sending highlights to the Chat Microservice
 * Used by both API endpoints and background workers
 */

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../api/shared/logging.inc.php';
require_once __DIR__ . '/../api/shared/retry_helpers.php';
require_once __DIR__ . '/../api/shared/error_classifier.php';

/**
 * Process a highlight job for the Chat Microservice
 *
 * @param array $payload Job payload containing highlight data
 * @param bool $verbose Enable verbose logging
 * @param QueueMetrics|null $queueMetrics Metrics collector (optional, for event tracking)
 * @param bool $useBatchImport Use batch import API (true for queued highlights, false for immediate with notes)
 * @return array Result with success status and metadata
 */
function processHighlightJob($payload, $verbose = false, $queueMetrics = null, $useBatchImport = true) {
    try {
        // Extract job data
        $highlightId = $payload['highlight_id'];
        $userId = $payload['user_id'];
        $bookId = $payload['book_id'];
        $retryCount = $payload['retry_count'] ?? 0;
        $maxRetries = $payload['max_retries'] ?? getRetryLimitForPriority('low');

        if ($verbose) {
            echo "    Processing highlight {$highlightId} for user {$userId}, book {$bookId} (attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1) . ")\n";
        }

        flog(LEVEL_INFO, "Processing highlight job for highlight {$highlightId}, retry {$retryCount}/{$maxRetries}", 'highlights');

        // Get highlight data from database
        global $pdo;
        if (!isset($pdo)) {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASSWORD,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                ]
            );
        }

        $stmt = $pdo->prepare("
            SELECT h.id, h.user_id, h.book_id, h.selected_text, h.chapter_number,
                   h.character_start, h.character_end, h.before_text, h.after_text,
                   un.note_text
            FROM highlights h
            LEFT JOIN user_notes un ON h.id = un.highlight_id
            WHERE h.id = ?
        ");
        $stmt->execute([$highlightId]);
        $highlight = $stmt->fetch();

        if (!$highlight) {
            throw new Exception("Highlight {$highlightId} not found in database");
        }

        // Fetch user reading progress for the book
        $progressStmt = $pdo->prepare("
            SELECT
                urp.current_chapter_id as chapter_number,
                urp.progress_percentage,
                urp.reading_position
            FROM user_reading_progress urp
            WHERE urp.user_id = ? AND urp.book_id = ?
        ");
        $progressStmt->execute([$highlight['user_id'], $highlight['book_id']]);
        $progressData = $progressStmt->fetch();

        // Parse reading position to extract chapter-level progress
        $chapterProgress = [];
        if ($progressData && !empty($progressData['reading_position'])) {
            $readingPosition = json_decode($progressData['reading_position'], true);
            if ($readingPosition && isset($readingPosition['chapter']) && isset($readingPosition['relativePosition'])) {
                // Convert relative position (0-1) to percentage (0-100)
                $chapterProgress[] = [
                    'chapter_number' => (int)$readingPosition['chapter'],
                    'progress_percentage' => (float)($readingPosition['relativePosition'] * 100)
                ];
            }
        } elseif ($progressData && isset($progressData['chapter_number'])) {
            // Fallback: use current chapter from progress table
            $chapterProgress[] = [
                'chapter_number' => (int)$progressData['chapter_number'],
                'progress_percentage' => (float)($progressData['progress_percentage'] ?? 0)
            ];
        }

        // Extract context if not already present
        $contextBefore = $highlight['before_text'];
        $contextAfter = $highlight['after_text'];

        if (empty($contextBefore) || empty($contextAfter)) {
            // Simplified call - just pass the highlight ID
            $context = extractHighlightContext($highlightId);

            if ($context) {
                $contextBefore = $context['before'] ?? $contextBefore;
                $contextAfter = $context['after'] ?? $contextAfter;

                // Update highlight with context for future use
                $updateStmt = $pdo->prepare("
                    UPDATE highlights
                    SET before_text = COALESCE(before_text, ?), after_text = COALESCE(after_text, ?)
                    WHERE id = ?
                ");
                $updateStmt->execute([$contextBefore, $contextAfter, $highlightId]);
            }
        }

        // Check circuit breaker before sending to AI service
        require_once __DIR__ . '/../components/CircuitBreaker.php';
        $circuitBreaker = new CircuitBreaker($pdo, 'chat_microservice', null, null, null, $queueMetrics);

        if (!$circuitBreaker->isCallAllowed()) {
            flog(LEVEL_WARNING, "Circuit breaker open - skipping highlight {$highlightId} (will retry when service recovers)", 'circuit_breaker');
            return [
                'success' => false,
                'error' => 'Circuit breaker open - AI service temporarily unavailable',
                'circuit_open' => true,
                'retry_count' => $retryCount,
                'max_retries' => $maxRetries
            ];
        }

        // Send to AI Service via direct HTTP POST
        $url = rtrim(DSPY_SERVICE_URL, '/') . '/embeddings/highlight';
        $payload = [
            'highlight_id' => (int)$highlight['id'],
            'book_id' => (int)$highlight['book_id'],
            'text' => $highlight['selected_text'],
            'context' => trim(($contextBefore ?? '') . ' ' . ($contextAfter ?? ''))
        ];

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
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
            $circuitBreaker->recordFailure($curlError);
            throw new Exception("Curl error sending highlight {$highlightId} to AI service: $curlError");
        }

        if ($httpCode >= 400) {
            $responseBody = json_decode($response, true);
            $errorMsg = $responseBody['detail'] ?? $response;

            // Check if error is "Book not found" - timing issue with async book upload
            if (strpos($errorMsg, 'not found') !== false) {
                throw new Exception("Book {$bookId} not found in AI service - book may not be uploaded yet. Highlight will retry.");
            }

            $circuitBreaker->recordFailure($errorMsg);
            throw new Exception("AI service returned HTTP $httpCode for highlight {$highlightId}: $errorMsg");
        }

        // Record successful circuit breaker call
        $circuitBreaker->recordSuccess();

        flog(LEVEL_INFO, "Highlight processing job completed for highlight {$highlightId}", 'highlights');

        return [
            'success' => true,
            'highlight_id' => $highlightId,
            'response' => $response
        ];

    } catch (Exception $e) {
        // Classify the error to determine retry strategy
        $classification = ErrorClassifier::classify($e);

        // Record circuit breaker failure if this error affects the circuit
        if ($classification['affects_circuit']) {
            if (isset($circuitBreaker)) {
                $circuitBreaker->recordFailure($e->getMessage());
            }
        }

        $logLevel = $classification['should_retry'] ? LEVEL_ERROR : LEVEL_WARNING;
        flog($logLevel, "Highlight processing job failed for highlight {$highlightId}: " . $classification['reason'] . " - " . ErrorClassifier::formatForLog($classification), 'highlights');
        flog(LEVEL_DEBUG, "Full error: " . $e->getMessage(), 'highlights');

        // Check if error is retryable
        if (!$classification['should_retry']) {
            // Non-retryable error - don't retry
            flog(LEVEL_ERROR, "Non-retryable error for highlight {$highlightId} - marking as permanently failed: {$classification['reason']}", 'highlights');

            return [
                'success' => false,
                'error' => $classification['reason'],
                'non_retryable' => true,
                'retry_count' => $retryCount,
                'max_retries' => $maxRetries
            ];
        }

        // Check if this is a "book not found" error (timing issue with async book upload)
        // Error classifier returns backoff_multiplier of 2.0 for book not found errors
        $isBookNotFoundError = $classification['backoff_multiplier'] >= 2.0 &&
                               strpos($classification['reason'], 'book') !== false;

        // Check if we should retry
        if ($retryCount < $maxRetries) {
            // For "book not found" errors, wait longer (book upload is async on microservice)
            // Use a fixed 2-minute delay to give the microservice time to process the book upload queue
            if ($isBookNotFoundError) {
                flog(LEVEL_INFO, "Book not found error detected - will retry in 2 minutes to allow async book upload to complete", 'highlights');
                // Sleep for 2 minutes before retrying (120 seconds)
                sleep(120);
            }

            // Queue a retry job
            require_once __DIR__ . '/../components/queue/BackgroundJobQueue.php';
            $queue = new BackgroundJobQueue();
            $newJobId = $queue->retryFailedHighlightJob($payload['job_id'] ?? 0, $highlightId, $e->getMessage());

            if ($newJobId) {
                flog(LEVEL_INFO, "Queued retry job {$newJobId} for highlight {$highlightId} with backoff multiplier {$classification['backoff_multiplier']}x", 'highlights');
            }
        } else {
            flog(LEVEL_ERROR, "Max retries exceeded for highlight {$highlightId} - permanently failed", 'highlights');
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
 * Extract context before and after highlight using pure SQL
 *
 * @param int $highlightId Highlight ID
 * @return array|null Context data or null if not found
 */
function extractHighlightContext($highlightId) {
    try {
        global $pdo;
        if (!isset($pdo)) {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER,
                DB_PASSWORD,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
            );
        }

        // Pure SQL solution: find position and extract context in one query
        // Uses MySQL LOCATE, SUBSTRING, and GREATEST/LEAST functions
        $stmt = $pdo->prepare("
            SELECT
                TRIM(SUBSTRING(
                    bc.content_text,
                    GREATEST(1, LOCATE(h.selected_text, bc.content_text) - 300),
                    300
                )) as context_before,
                TRIM(SUBSTRING(
                    bc.content_text,
                    LOCATE(h.selected_text, bc.content_text) + CHAR_LENGTH(h.selected_text),
                    300
                )) as context_after,
                LOCATE(h.selected_text, bc.content_text) as text_position
            FROM highlights h
            INNER JOIN book_content bc ON
                bc.book_id = h.book_id
                AND bc.chapter_number = h.chapter_number
                AND bc.content_type = 'chapter'
            WHERE h.id = ?
            AND LOCATE(h.selected_text, bc.content_text) > 0
        ");

        $stmt->execute([$highlightId]);
        $result = $stmt->fetch();

        if (!$result || $result['text_position'] == 0) {
            flog(LEVEL_WARNING, "Could not find highlight text in book content for highlight {$highlightId}", 'highlights');
            return null;
        }

        return [
            'before' => $result['context_before'],
            'after' => $result['context_after'],
            'position' => $result['text_position'] - 1 // Convert to 0-based index
        ];

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Failed to extract highlight context: " . $e->getMessage(), 'highlights');
        return null;
    }
}
