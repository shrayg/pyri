<?php
/**
 * Transaction Helper Functions
 * 
 * Provides standardized transaction management utilities across the Pyri system.
 * These functions implement best practices for database transaction safety,
 * error handling, deadlock retry patterns, and performance monitoring.
 * 
 * Feature 036: Database Transaction Safety Implementation
 */

require_once __DIR__ . '/db.inc.php';
require_once __DIR__ . '/../../config/config.inc.php';

/**
 * Execute a function within a database transaction with automatic retry on deadlock
 * 
 * @param callable $operation The operation to execute within transaction
 * @param array $connectionParams Database connection parameters (optional)
 * @param int $maxRetries Maximum retry attempts for deadlocks (default: 3)
 * @param int $retryDelayMs Base delay in milliseconds between retries (default: 100)
 * @return mixed The result of the operation function
 * @throws Exception If transaction fails after all retries
 */
function executeInTransaction(callable $operation, array $connectionParams = [], int $maxRetries = 3, int $retryDelayMs = 100) {
    $startTime = microtime(true);
    $transactionId = uniqid('txn_', true);
    
    // Use provided connection or get default
    $db = !empty($connectionParams) ? getCustomDbConnection($connectionParams) : getDbConnection();
    
    if (!$db) {
        throw new Exception("Database connection failed for transaction {$transactionId}");
    }
    
    $attempt = 0;
    $lastException = null;
    
    while ($attempt <= $maxRetries) {
        $attempt++;
        $attemptStartTime = microtime(true);
        
        try {
            // Begin transaction
            if ($db instanceof PDO) {
                $db->beginTransaction();
                flog(LEVEL_DEBUG, "Transaction {$transactionId} started (attempt {$attempt})", 'transaction');
            } else {
                // mysqli connection
                global $dblink;
                if (!$dblink) $dblink = $db;
                mysqli_begin_transaction($dblink);
                flog(LEVEL_DEBUG, "Transaction {$transactionId} started (attempt {$attempt}) [mysqli]", 'transaction');
            }
            
            // Execute the operation
            $result = $operation($db);
            
            // Commit transaction
            if ($db instanceof PDO) {
                $db->commit();
            } else {
                mysqli_commit($dblink);
            }
            
            $duration = round((microtime(true) - $startTime) * 1000, 2);
            flog(LEVEL_INFO, "Transaction {$transactionId} committed successfully in {$duration}ms (attempt {$attempt})", 'transaction');
            
            return $result;
            
        } catch (Exception $e) {
            $lastException = $e;
            $attemptDuration = round((microtime(true) - $attemptStartTime) * 1000, 2);
            
            // Rollback transaction
            try {
                if ($db instanceof PDO && $db->inTransaction()) {
                    $db->rollback();
                } elseif (!($db instanceof PDO)) {
                    mysqli_rollback($dblink);
                }
            } catch (Exception $rollbackException) {
                flog(LEVEL_ERROR, "Transaction {$transactionId} rollback failed: " . $rollbackException->getMessage(), 'transaction');
            }
            
            // Check if this is a deadlock error that we should retry
            if ($attempt <= $maxRetries && isRetryableError($e)) {
                $delay = $retryDelayMs * $attempt; // Exponential backoff
                flog(LEVEL_WARNING, "Transaction {$transactionId} deadlock detected (attempt {$attempt}), retrying in {$delay}ms: " . $e->getMessage(), 'transaction');
                usleep($delay * 1000); // Convert to microseconds
                continue;
            }
            
            // Log final failure
            $totalDuration = round((microtime(true) - $startTime) * 1000, 2);
            flog(LEVEL_ERROR, "Transaction {$transactionId} failed after {$attempt} attempts in {$totalDuration}ms: " . $e->getMessage(), 'transaction');
            throw $e;
        }
    }
    
    // This should never be reached, but just in case
    if ($lastException) {
        throw $lastException;
    }
    
    throw new Exception("Transaction {$transactionId} failed for unknown reason");
}

/**
 * Check if an exception represents a retryable database error (deadlock, timeout, etc.)
 * 
 * @param Exception $e The exception to check
 * @return bool True if the error should be retried
 */
function isRetryableError(Exception $e): bool {
    $message = strtolower($e->getMessage());
    $code = $e->getCode();
    
    // MySQL deadlock error codes
    $retryableCodes = [
        1213, // ER_LOCK_DEADLOCK: Deadlock found when trying to get lock
        1205, // ER_LOCK_WAIT_TIMEOUT: Lock wait timeout exceeded
        1020, // ER_CHECKREAD: Record has changed since last read in table
        1689, // ER_BINLOG_UNSAFE_STATEMENT: Statement may not be safe to log in statement format
    ];
    
    if (in_array($code, $retryableCodes)) {
        return true;
    }
    
    // Check for deadlock-related messages
    $retryablePatterns = [
        'deadlock found when trying to get lock',
        'lock wait timeout exceeded',
        'try restarting transaction',
        'duplicate entry',
        'connection lost',
        'server has gone away'
    ];
    
    foreach ($retryablePatterns as $pattern) {
        if (strpos($message, $pattern) !== false) {
            return true;
        }
    }
    
    return false;
}

/**
 * Execute a batch operation with transaction boundaries per batch
 * 
 * @param array $data Array of data items to process
 * @param callable $batchOperation Function to execute per batch
 * @param int $batchSize Number of items per batch (default: 100)
 * @param string $operationName Name for logging purposes
 * @return array Statistics about the batch processing
 */
function executeBatchInTransaction(array $data, callable $batchOperation, int $batchSize = 100, string $operationName = 'batch'): array {
    $totalItems = count($data);
    $totalBatches = ceil($totalItems / $batchSize);
    $processedItems = 0;
    $failedItems = 0;
    $startTime = microtime(true);
    
    flog(LEVEL_INFO, "Starting {$operationName} processing: {$totalItems} items in {$totalBatches} batches", 'transaction');
    
    for ($batchNum = 1; $batchNum <= $totalBatches; $batchNum++) {
        $batchStart = ($batchNum - 1) * $batchSize;
        $batchData = array_slice($data, $batchStart, $batchSize);
        $batchSize = count($batchData);
        
        try {
            $result = executeInTransaction(function($db) use ($batchOperation, $batchData, $batchNum) {
                return $batchOperation($db, $batchData, $batchNum);
            });
            
            $processedItems += $batchSize;
            flog(LEVEL_DEBUG, "{$operationName} batch {$batchNum}/{$totalBatches} completed: {$batchSize} items", 'transaction');
            
        } catch (Exception $e) {
            $failedItems += $batchSize;
            flog(LEVEL_ERROR, "{$operationName} batch {$batchNum}/{$totalBatches} failed: " . $e->getMessage(), 'transaction');
            
            // Decide whether to continue with remaining batches or abort
            // For now, continue processing (can be made configurable)
            continue;
        }
    }
    
    $duration = round((microtime(true) - $startTime) * 1000, 2);
    $stats = [
        'total_items' => $totalItems,
        'processed_items' => $processedItems,
        'failed_items' => $failedItems,
        'total_batches' => $totalBatches,
        'duration_ms' => $duration,
        'success_rate' => $totalItems > 0 ? round(($processedItems / $totalItems) * 100, 2) : 0
    ];
    
    flog(LEVEL_INFO, "{$operationName} processing completed: {$processedItems}/{$totalItems} items in {$duration}ms ({$stats['success_rate']}% success)", 'transaction');
    
    return $stats;
}

/**
 * Create a transaction checkpoint that can be rolled back to
 * Note: This uses PDO savepoints - only available with PDO connections
 * 
 * @param PDO $db PDO database connection
 * @param string $savepointName Name for the savepoint
 * @return string The savepoint name (for rollback)
 */
function createTransactionSavepoint(PDO $db, string $savepointName = null): string {
    if (!$savepointName) {
        $savepointName = 'sp_' . uniqid();
    }
    
    // Validate savepoint name to prevent SQL injection
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $savepointName)) {
        throw new Exception("Invalid savepoint name: must contain only alphanumeric characters and underscores");
    }
    
    // Ensure we're in a transaction
    if (!$db->inTransaction()) {
        throw new Exception("Cannot create savepoint outside of transaction");
    }
    
    // Use prepared statement pattern for security
    $stmt = $db->prepare("SAVEPOINT `{$savepointName}`");
    $stmt->execute();
    flog(LEVEL_DEBUG, "Transaction savepoint created", 'transaction');
    
    return $savepointName;
}

/**
 * Rollback to a specific savepoint
 * 
 * @param PDO $db PDO database connection
 * @param string $savepointName Name of the savepoint to rollback to
 */
function rollbackToSavepoint(PDO $db, string $savepointName): void {
    // Validate savepoint name to prevent SQL injection
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $savepointName)) {
        throw new Exception("Invalid savepoint name: must contain only alphanumeric characters and underscores");
    }
    
    if (!$db->inTransaction()) {
        throw new Exception("Cannot rollback to savepoint outside of transaction");
    }
    
    $stmt = $db->prepare("ROLLBACK TO SAVEPOINT `{$savepointName}`");
    $stmt->execute();
    flog(LEVEL_INFO, "Rolled back to savepoint", 'transaction');
}

/**
 * Release a savepoint (cleanup)
 * 
 * @param PDO $db PDO database connection  
 * @param string $savepointName Name of the savepoint to release
 */
function releaseSavepoint(PDO $db, string $savepointName): void {
    // Validate savepoint name to prevent SQL injection
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $savepointName)) {
        throw new Exception("Invalid savepoint name: must contain only alphanumeric characters and underscores");
    }
    
    if (!$db->inTransaction()) {
        return; // Savepoint doesn't exist outside transaction
    }
    
    $stmt = $db->prepare("RELEASE SAVEPOINT `{$savepointName}`");
    $stmt->execute();
    flog(LEVEL_DEBUG, "Released savepoint", 'transaction');
}

/**
 * Monitor transaction performance and log slow queries
 * 
 * @param string $operation Operation name for logging
 * @param float $startTime Start time from microtime(true)
 * @param int $affectedRows Number of rows affected (optional)
 * @param int $slowQueryThresholdMs Threshold in ms to log as slow (default: 1000ms)
 */
function logTransactionPerformance(string $operation, float $startTime, int $affectedRows = 0, int $slowQueryThresholdMs = 1000): void {
    $duration = round((microtime(true) - $startTime) * 1000, 2);
    
    if ($duration > $slowQueryThresholdMs) {
        flog(LEVEL_WARNING, "Slow transaction detected: {$operation} took {$duration}ms (affected rows: {$affectedRows})", 'performance');
    } else {
        flog(LEVEL_DEBUG, "Transaction completed: {$operation} took {$duration}ms (affected rows: {$affectedRows})", 'performance');
    }
}

/**
 * Validate that all required tables exist before starting transaction
 * 
 * @param array $requiredTables Array of table names to validate
 * @param mixed $db Database connection (PDO or mysqli)
 * @throws Exception If any required table doesn't exist
 */
function validateRequiredTables(array $requiredTables, $db): void {
    foreach ($requiredTables as $table) {
        try {
            if ($db instanceof PDO) {
                $stmt = $db->prepare("SELECT 1 FROM {$table} LIMIT 1");
                $stmt->execute();
            } else {
                // mysqli connection
                global $dblink;
                if (!$dblink) $dblink = $db;
                $result = mysqli_query($dblink, "SELECT 1 FROM {$table} LIMIT 1");
                if (!$result) {
                    throw new Exception("Table validation failed: " . mysqli_error($dblink));
                }
            }
        } catch (Exception $e) {
            throw new Exception("Required table '{$table}' does not exist or is not accessible: " . $e->getMessage());
        }
    }
    
    flog(LEVEL_DEBUG, "Table validation passed for: " . implode(', ', $requiredTables), 'transaction');
}

/**
 * Get database connection with custom parameters
 * 
 * @param array $params Connection parameters
 * @return PDO Database connection
 */
function getCustomDbConnection(array $params): PDO {
    $host = $params['host'] ?? DB_HOST;
    $port = $params['port'] ?? DB_PORT;
    $database = $params['database'] ?? DB_NAME;
    $username = $params['username'] ?? DB_USERNAME;
    $password = $params['password'] ?? DB_PASSWORD;
    
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";
    
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))"
    ];
    
    return new PDO($dsn, $username, $password, $options);
}