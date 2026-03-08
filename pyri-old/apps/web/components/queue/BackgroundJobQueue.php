<?php
require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/../../api/shared/db.inc.php';
require_once __DIR__ . '/../../api/shared/logging.inc.php';
require_once __DIR__ . '/../../api/shared/retry_helpers.php';

use n0nag0n\Job_Queue;

/**
 * Background Job Queue for PKG Processing
 * Handles async processing of PKG integration using simple-job-queue
 */
class BackgroundJobQueue {
    // Priority levels for job queue
    // Higher numbers = higher priority = processed first
    const PRIORITY_CRITICAL = 100;  // Book embeddings (must process first to avoid "book not found" errors)
    const PRIORITY_HIGH = 50;       // Restore/delete operations that other jobs may depend on
    const PRIORITY_NORMAL = 10;     // Batch imports, writing projects
    const PRIORITY_LOW = 1;         // Individual highlights, cleanup jobs

    private $jobQueue;
    private $pdo;
    
    public function __construct() {
        // Initialize PDO connection directly from config
        $this->pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASSWORD,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ]
        );
        
        // Initialize job queue with MySQL adapter
        $this->jobQueue = new Job_Queue('mysql', [
            'mysql' => [
                'table_name' => 'job_queue_jobs',
                'use_compression' => false // Disable compression to avoid MySQL encoding issues
            ]
        ]);
        
        $this->jobQueue->addQueueConnection($this->pdo);
    }
    
    
    /**
     * Get queue statistics
     */
    public function getQueueStats() {
        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    pipeline,
                    COUNT(*) as total_jobs,
                    COUNT(CASE WHEN is_reserved = 0 AND is_buried = 0 THEN 1 END) as pending_jobs,
                    COUNT(CASE WHEN is_reserved = 1 THEN 1 END) as processing_jobs,
                    COUNT(CASE WHEN is_buried = 1 THEN 1 END) as failed_jobs
                FROM job_queue_jobs
                WHERE pipeline IN ('pkg_processing', 'note_processing', 'embedding_generation', 'highlight_processing')
                GROUP BY pipeline
            ");
            $stmt->execute();
            
            return $stmt->fetchAll();
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to get queue stats: " . $e->getMessage(), 'queue');
            return null;
        }
    }
    
    /**
     * Queue a book embedding generation job for the Chat Microservice
     * This is critical functionality with retry support
     */
    public function queueBookEmbeddingJob($bookId, $retryCount = 0, $maxRetries = null) {
        try {
            // Get max retries from tiered configuration if not specified
            if ($maxRetries === null) {
                $maxRetries = getRetryLimitForPriority('critical');
            }

            flog(LEVEL_INFO, "Queuing embedding generation job for book {$bookId}, attempt " . ($retryCount + 1) . " of " . ($maxRetries + 1), 'queue');

            // Select the unified processing pipeline (all jobs use highlight_processing)
            $this->jobQueue->selectPipeline('highlight_processing');
            flog(LEVEL_DEBUG, "Pipeline 'highlight_processing' selected for embedding job", 'queue');

            // Create minimal job payload with just book_id
            $jobPayload = [
                'book_id' => $bookId,
                'job_type' => 'microservice_embedding',
                'retry_count' => $retryCount,
                'max_retries' => $maxRetries,
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Validate payload can be JSON encoded
            $jobPayloadJson = json_encode($jobPayload);
            if ($jobPayloadJson === false) {
                throw new Exception("Job payload cannot be JSON encoded for book {$bookId}");
            }

            // Queue the job with CRITICAL priority to ensure it processes before highlights
            // Book embeddings MUST complete before highlights can be processed
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobId = $this->jobQueue->addJob($jobPayloadJson, 0, self::PRIORITY_CRITICAL);

            if ($jobId) {
                flog(LEVEL_INFO, "Embedding generation job queued successfully for book {$bookId} with job ID: " . (is_array($jobId) ? json_encode($jobId) : $jobId), 'queue');
                return $jobId;
            } else {
                flog(LEVEL_ERROR, "Failed to queue embedding generation job for book {$bookId} - no job ID returned", 'queue');
                return false;
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue embedding generation job for book {$bookId}: " . $e->getMessage(), 'queue');
            flog(LEVEL_ERROR, "Stack trace: " . $e->getTraceAsString(), 'queue');
            return false;
        }
    }

    /**
     * Process a failed embedding generation job with retry logic
     */
    public function retryFailedEmbeddingJob($jobId, $bookId, $errorMessage) {
        try {
            flog(LEVEL_WARNING, "Handling failed embedding job {$jobId} for book {$bookId}: {$errorMessage}", 'queue');

            // Get the original job from the queue
            $stmt = $this->pdo->prepare("
                SELECT job_data, added_dt
                FROM job_queue_jobs
                WHERE id = ? AND pipeline = 'embedding_generation'
            ");
            $stmt->execute([$jobId]);
            $job = $stmt->fetch();

            if (!$job) {
                flog(LEVEL_ERROR, "Failed job {$jobId} not found in queue", 'queue');
                return false;
            }

            // Decode the job payload
            $jobPayload = json_decode($job['job_data'], true);
            if (!$jobPayload) {
                flog(LEVEL_ERROR, "Failed to decode job payload for job {$jobId}", 'queue');
                return false;
            }

            $retryCount = ($jobPayload['retry_count'] ?? 0) + 1;
            $maxRetries = $jobPayload['max_retries'] ?? getRetryLimitForPriority('critical');

            // Check if we've exceeded max retries
            if ($retryCount > $maxRetries) {
                flog(LEVEL_ERROR, "Max retries ({$maxRetries}) exceeded for book {$bookId} embedding generation. Marking as permanently failed.", 'queue');

                // Mark job as buried (permanently failed)
                $stmt = $this->pdo->prepare("
                    UPDATE job_queue_jobs
                    SET is_buried = 1,
                        job_data = JSON_SET(job_data, '$.error_message', ?),
                        job_data = JSON_SET(job_data, '$.failed_at', ?)
                    WHERE id = ?
                ");
                $stmt->execute([$errorMessage, date('Y-m-d H:i:s'), $jobId]);

                // Log critical failure for monitoring
                flog(LEVEL_FATAL, "CRITICAL: Embedding generation permanently failed for book {$bookId} after {$maxRetries} attempts", 'queue');

                return false;
            }

            // Calculate exponential backoff delay with jitter (in seconds)
            $backoffDelay = calculateRetryDelay($retryCount - 1); // -1 because retryCount is 1-based here

            flog(LEVEL_INFO, "Scheduling retry {$retryCount} of {$maxRetries} for book {$bookId} with {$backoffDelay} second delay (" . formatRetryDelay($backoffDelay) . ")", 'queue');

            // Queue a new retry job with increased retry count
            $newJobId = $this->queueBookEmbeddingJob(
                $bookId,
                $retryCount,
                $maxRetries
            );

            if ($newJobId) {
                // Mark original job as completed (replaced by retry)
                $stmt = $this->pdo->prepare("
                    DELETE FROM job_queue_jobs WHERE id = ?
                ");
                $stmt->execute([$jobId]);

                flog(LEVEL_INFO, "Retry job {$newJobId} created for book {$bookId}", 'queue');
                return $newJobId;
            } else {
                flog(LEVEL_ERROR, "Failed to create retry job for book {$bookId}", 'queue');
                return false;
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to retry embedding job {$jobId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Clean up old completed jobs (called by cron)
     */
    public function cleanupOldJobs($daysOld = 7) {
        try {
            $stmt = $this->pdo->prepare("
                DELETE FROM job_queue_jobs
                WHERE pipeline IN ('pkg_processing', 'note_processing', 'embedding_generation')
                AND is_buried = 0
                AND is_reserved = 0
                AND added_dt < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$daysOld]);

            $deletedCount = $stmt->rowCount();
            flog(LEVEL_INFO, "Cleaned up {$deletedCount} old processing jobs", 'queue');

            return $deletedCount;

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to cleanup old jobs: " . $e->getMessage(), 'queue');
            return 0;
        }
    }

    /**
     * Get failed embedding generation jobs for monitoring
     */
    public function getFailedEmbeddingJobs($limit = 10) {
        try {
            $stmt = $this->pdo->prepare("
                SELECT
                    id,
                    job_data,
                    added_dt,
                    is_buried
                FROM job_queue_jobs
                WHERE pipeline = 'embedding_generation'
                AND is_buried = 1
                ORDER BY added_dt DESC
                LIMIT ?
            ");
            $stmt->execute([$limit]);

            $failedJobs = [];
            while ($row = $stmt->fetch()) {
                $jobData = json_decode($row['job_data'], true);
                $failedJobs[] = [
                    'job_id' => $row['id'],
                    'book_id' => $jobData['book_id'] ?? null,
                    'retry_count' => $jobData['retry_count'] ?? 0,
                    'error_message' => $jobData['error_message'] ?? 'Unknown error',
                    'failed_at' => $jobData['failed_at'] ?? $row['added_dt']
                ];
            }

            return $failedJobs;

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to get failed embedding jobs: " . $e->getMessage(), 'queue');
            return [];
        }
    }

    /**
     * Queue a highlight processing job for the Chat Microservice
     */
    public function queueHighlightProcessingJob($userId, $bookId, $highlightId) {
        try {
            flog(LEVEL_DEBUG, "Starting to queue highlight processing job for highlight {$highlightId}", 'queue');

            // Select the highlight processing pipeline
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = json_encode([
                'job_type' => 'highlight_processing',
                'user_id' => $userId,
                'book_id' => $bookId,
                'highlight_id' => $highlightId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('low'), // Individual highlights: LOW priority
                'created_at' => date('Y-m-d H:i:s')
            ], JSON_THROW_ON_ERROR);

            // Add job to queue with LOW priority (individual highlights are less critical)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobId = $this->jobQueue->addJob($payload, 0, self::PRIORITY_LOW);

            if ($jobId) {
                $jobIdStr = is_array($jobId) ? json_encode($jobId) : (string)$jobId;
                flog(LEVEL_INFO, "Highlight processing job {$jobIdStr} queued for highlight {$highlightId}", 'queue');
                return $jobId;
            } else {
                throw new Exception('Failed to add highlight job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue highlight processing job: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Retry a failed highlight job
     */
    public function retryFailedHighlightJob($originalJobId, $highlightId, $errorMessage) {
        try {
            // Get original job data to extract retry count
            $stmt = $this->pdo->prepare("SELECT job_data FROM job_queue_jobs WHERE id = ?");
            $stmt->execute([$originalJobId]);
            $originalJob = $stmt->fetch();

            $retryCount = 0;
            if ($originalJob) {
                $jobData = json_decode($originalJob['job_data'], true);
                $retryCount = ($jobData['retry_count'] ?? 0) + 1;
            }

            // Select the highlight processing pipeline
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create retry job payload
            $payload = json_encode([
                'job_type' => 'highlight_processing',
                'highlight_id' => $highlightId,
                'retry_count' => $retryCount,
                'max_retries' => getRetryLimitForPriority('low'), // Individual highlights: LOW priority
                'original_job_id' => $originalJobId,
                'error_message' => $errorMessage,
                'failed_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s')
            ], JSON_THROW_ON_ERROR);

            // Calculate exponential backoff delay with jitter
            $delay = calculateRetryDelay($retryCount - 1); // -1 because retryCount is 1-based here

            // Add retry job to queue
            $jobId = $this->jobQueue->addJob($payload, $delay);

            if ($jobId) {
                flog(LEVEL_INFO, "Retry highlight job {$jobId} queued for highlight {$highlightId} (retry {$retryCount}, delay {$delay}s)", 'queue');
                return $jobId;
            } else {
                throw new Exception('Failed to add retry highlight job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue retry highlight job: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a batch highlight import job for sending all imported highlights to microservice
     */
    public function queueBatchHighlightImportJob($importId, $userId, $bookId) {
        try {
            flog(LEVEL_INFO, "Queuing batch highlight import job for import " . (is_array($importId) ? json_encode($importId) : $importId), 'queue');

            // Select the highlight processing pipeline
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload with import details
            $payload = [
                'job_type' => 'batch_highlight_import',
                'import_id' => $importId,
                'user_id' => $userId,
                'book_id' => $bookId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('normal') // Batch imports: NORMAL priority
            ];

            // Add job to queue with NORMAL priority (waits for book embeddings to complete)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_NORMAL);

            if ($jobResult) {
                // Handle both array and scalar return values from Job_Queue
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Batch highlight import job {$jobId} queued successfully for import " . (is_array($importId) ? json_encode($importId) : $importId), 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add batch highlight import job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue batch highlight import job for import " . (is_array($importId) ? json_encode($importId) : $importId) . ": " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a delete user book job - remove book from user's library in microservice
     */
    public function queueDeleteUserBookJob($userId, $bookId) {
        try {
            flog(LEVEL_INFO, "Queuing delete user book job for book {$bookId}, user {$userId}", 'queue');

            // Select the embedding generation pipeline (same as book operations)
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = [
                'job_type' => 'delete_user_book',
                'book_id' => $bookId,
                'user_id' => $userId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('high'), // Delete operations: HIGH priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with HIGH priority (deletion affects other operations)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_HIGH);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Delete user book job {$jobId} queued successfully for book {$bookId}, user {$userId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add delete user book job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue delete user book job for book {$bookId}, user {$userId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a delete highlight job - remove specific highlight from microservice
     */
    public function queueDeleteHighlightJob($highlightId) {
        try {
            flog(LEVEL_INFO, "Queuing delete highlight job for highlight {$highlightId}", 'queue');

            // Select the highlight processing pipeline
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = [
                'job_type' => 'delete_highlight',
                'highlight_id' => $highlightId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('low'), // Individual delete: LOW priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with LOW priority (individual delete operations)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_LOW);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Delete highlight job {$jobId} queued successfully for highlight {$highlightId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add delete highlight job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue delete highlight job for highlight {$highlightId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a delete all highlights job - remove all highlights for user/book from microservice
     */
    public function queueDeleteAllHighlightsJob($userId, $bookId) {
        try {
            flog(LEVEL_INFO, "Queuing delete all highlights job for book {$bookId}, user {$userId}", 'queue');

            // Select the highlight processing pipeline
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = [
                'job_type' => 'delete_all_highlights',
                'book_id' => $bookId,
                'user_id' => $userId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('high'), // Bulk delete: HIGH priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with HIGH priority (bulk delete affects other operations)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_HIGH);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Delete all highlights job {$jobId} queued successfully for book {$bookId}, user {$userId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add delete all highlights job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue delete all highlights job for book {$bookId}, user {$userId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a restore book job - restore book to user's library in microservice after soft delete
     */
    public function queueRestoreUserBookJob($userId, $bookId) {
        try {
            flog(LEVEL_INFO, "Queuing restore user book job for book {$bookId}, user {$userId}", 'queue');

            // Select the embedding generation pipeline (same as book operations)
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = [
                'job_type' => 'restore_user_book',
                'book_id' => $bookId,
                'user_id' => $userId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('high'), // Restore operations: HIGH priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with HIGH priority (restoration affects other operations)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_HIGH);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Restore user book job {$jobId} queued successfully for book {$bookId}, user {$userId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add restore user book job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue restore user book job for book {$bookId}, user {$userId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a save writing project job - send writing project to chat microservice for embeddings
     * Throttled to prevent overwhelming the queue (only one pending job per writing project)
     */
    public function queueSaveWritingProjectJob($userId, $writingId) {
        try {
            // Use MySQL GET_LOCK to prevent race conditions when checking for duplicate jobs
            // Lock name includes writing_id to allow parallel processing of different projects
            $lockName = "writing_save_{$writingId}";
            $lockTimeout = 2; // 2 second timeout

            // Acquire lock - returns "1" (string) if successful, "0" if timeout, NULL on error
            $lockStmt = $this->pdo->prepare("SELECT GET_LOCK(?, ?)");
            $lockStmt->execute([$lockName, $lockTimeout]);
            $lockResult = $lockStmt->fetchColumn();

            if ($lockResult !== '1') {
                flog(LEVEL_WARNING, "Failed to acquire lock '{$lockName}' for writing {$writingId} queue operation (result: " . var_export($lockResult, true) . ")", 'queue');
                return false;
            }

            try {
                // Check if there's already a pending (unreserved) job for this writing project
                // This prevents queue flooding - worker will always process the latest data anyway
                $pendingCheck = $this->pdo->prepare("
                    SELECT id, added_dt
                    FROM job_queue_jobs
                    WHERE pipeline = 'highlight_processing'
                      AND JSON_EXTRACT(payload, '$.job_type') = 'save_writing_project'
                      AND CAST(JSON_EXTRACT(payload, '$.writing_id') AS UNSIGNED) = ?
                      AND is_reserved = 0
                      AND is_buried = 0
                    ORDER BY added_dt DESC
                    LIMIT 1
                ");
                $pendingCheck->execute([(int)$writingId]);
                $pendingJob = $pendingCheck->fetch(PDO::FETCH_ASSOC);

                flog(LEVEL_DEBUG, "Throttle check for writing {$writingId}: " . ($pendingJob ? "Found pending job {$pendingJob['id']}" : "No pending job found"), 'queue');

                if ($pendingJob) {
                    $timeSinceQueued = time() - strtotime($pendingJob['added_dt']);
                    flog(LEVEL_DEBUG, "Throttling: Pending job {$pendingJob['id']} exists for writing {$writingId} (queued {$timeSinceQueued}s ago). Skipping duplicate.", 'queue');
                    return false; // Throttled - pending job already exists
                }

            flog(LEVEL_INFO, "Queuing save writing project job for writing {$writingId}, user {$userId}", 'queue');

            // Select the embedding generation pipeline (same as book operations)
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create minimal job payload - data will be fetched in worker
            $payload = [
                'job_type' => 'save_writing_project',
                'writing_id' => $writingId,
                'user_id' => $userId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('normal'), // Writing projects: NORMAL priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with NORMAL priority (writing projects are similar to batch imports)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_NORMAL);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Save writing project job {$jobId} queued successfully for writing {$writingId}, user {$userId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add save writing project job to queue');
            }

            } finally {
                // Always release the lock, even if an error occurred
                $releaseStmt = $this->pdo->prepare("SELECT RELEASE_LOCK(?)");
                $releaseStmt->execute([$lockName]);
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue save writing project job for writing {$writingId}, user {$userId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }

    /**
     * Queue a delete writing project job - remove writing project from chat microservice
     */
    public function queueDeleteWritingProjectJob($writingId) {
        try {
            flog(LEVEL_INFO, "Queuing delete writing project job for writing {$writingId}", 'queue');

            // Select the embedding generation pipeline (same as writing operations)
            $this->jobQueue->selectPipeline('highlight_processing');

            // Create job payload
            $payload = [
                'job_type' => 'delete_writing_project',
                'writing_id' => $writingId,
                'retry_count' => 0,
                'max_retries' => getRetryLimitForPriority('low'), // Delete writing project: LOW priority
                'created_at' => date('Y-m-d H:i:s')
            ];

            // Add job to queue with HIGH priority (deletion affects other operations)
            // addJob signature: addJob($payload, $delay, $priority, $time_to_retry)
            $jobResult = $this->jobQueue->addJob(json_encode($payload), 0, self::PRIORITY_HIGH);

            if ($jobResult) {
                $jobId = is_array($jobResult) ? (isset($jobResult['id']) ? $jobResult['id'] : $jobResult) : $jobResult;
                flog(LEVEL_INFO, "Delete writing project job {$jobId} queued successfully for writing {$writingId}", 'queue');
                return $jobResult;
            } else {
                throw new Exception('Failed to add delete writing project job to queue');
            }

        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Failed to queue delete writing project job for writing {$writingId}: " . $e->getMessage(), 'queue');
            return false;
        }
    }
}