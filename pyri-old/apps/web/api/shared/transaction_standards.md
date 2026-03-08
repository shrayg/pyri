# Database Transaction Safety Standards
**Feature 036: Database Transaction Safety Implementation**

## Overview
This document defines the standards and best practices for implementing database transaction safety across the Pyri system. All developers must follow these guidelines when working with multi-step database operations.

## Core Principles

### 1. ACID Compliance
All multi-step database operations MUST maintain ACID properties:
- **Atomicity**: All operations in a transaction succeed or all fail
- **Consistency**: Database remains in valid state before and after transaction
- **Isolation**: Concurrent transactions do not interfere with each other
- **Durability**: Committed transactions persist even after system failure

### 2. Transaction Boundaries
- **Single Responsibility**: Each transaction should represent one logical business operation
- **Minimal Scope**: Keep transactions as short as possible to reduce lock contention
- **Clear Boundaries**: Explicitly define where transactions begin and end
- **No Nested Transactions**: Use savepoints for sub-operations within transactions

## Implementation Standards

### 3. Required Transaction Wrapper Pattern

#### For PDO Connections:
```php
$db = getDbConnection();
$db->beginTransaction();

try {
    // Validate prerequisites
    validateRequiredTables(['table1', 'table2'], $db);
    
    // Perform business logic operations
    $result1 = $db->prepare("INSERT INTO table1...")->execute([...]);
    if (!$result1) {
        throw new Exception("Failed to insert into table1");
    }
    
    $result2 = $db->prepare("UPDATE table2...")->execute([...]);
    if (!$result2) {
        throw new Exception("Failed to update table2");
    }
    
    // Commit transaction
    $db->commit();
    flog(LEVEL_INFO, "Transaction completed successfully", 'transaction');
    
    return $successResult;
    
} catch (Exception $e) {
    // Always rollback on error
    $db->rollback();
    flog(LEVEL_ERROR, "Transaction failed: " . $e->getMessage(), 'transaction');
    throw $e;
}
```

#### For mysqli Connections:
```php
global $dblink;
mysqli_begin_transaction($dblink);

try {
    // Validate and execute operations
    $result1 = sqlQuery("INSERT INTO table1...", 'ss', [$param1, $param2]);
    if (!$result1) {
        throw new Exception("Failed to insert into table1");
    }
    
    $result2 = sqlQuery("UPDATE table2...", 'i', [$id]);
    if (!$result2) {
        throw new Exception("Failed to update table2");  
    }
    
    // Commit transaction
    mysqli_commit($dblink);
    flog(LEVEL_INFO, "Transaction completed successfully", 'transaction');
    
} catch (Exception $e) {
    // Always rollback on error
    mysqli_rollback($dblink);
    flog(LEVEL_ERROR, "Transaction failed: " . $e->getMessage(), 'transaction');
    throw $e;
}
```

### 4. Using Transaction Helper Functions (Recommended)

```php
require_once __DIR__ . '/transaction_helpers.php';

$result = executeInTransaction(function($db) {
    // Your business logic here
    $stmt1 = $db->prepare("INSERT INTO table1 (col1, col2) VALUES (?, ?)");
    $stmt1->execute([$value1, $value2]);
    
    $stmt2 = $db->prepare("UPDATE table2 SET col1 = ? WHERE id = ?");
    $stmt2->execute([$newValue, $id]);
    
    return ['success' => true, 'affected_rows' => 2];
});
```

## Error Handling Standards

### 5. Exception Handling Requirements

#### Mandatory Validation Checks:
- **Parameter Validation**: Validate all input parameters before starting transaction
- **Business Logic Validation**: Check business rules and constraints
- **Data Integrity Checks**: Verify relationships and referential integrity
- **Result Validation**: Confirm each operation succeeded before proceeding

#### Error Handling Pattern:
```php
try {
    // Input validation
    if (empty($required_param)) {
        throw new Exception("Required parameter missing: required_param");
    }
    
    if ($numeric_param < 1 || $numeric_param > 100) {
        throw new Exception("Parameter out of range: numeric_param must be 1-100");
    }
    
    $db->beginTransaction();
    
    // Business operation with result checking
    $result = $db->prepare($sql)->execute($params);
    if (!$result) {
        throw new Exception("Database operation failed: " . $db->errorInfo()[2]);
    }
    
    $affectedRows = $stmt->rowCount();
    if ($affectedRows === 0) {
        throw new Exception("No rows were affected - operation may have failed");
    }
    
    $db->commit();
    
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollback();
    }
    
    // Log with appropriate level
    $level = ($e->getCode() === 1213) ? LEVEL_WARNING : LEVEL_ERROR; // 1213 = deadlock
    flog($level, "Transaction failed in " . __METHOD__ . ": " . $e->getMessage(), 'transaction');
    
    throw $e; // Re-throw for caller handling
}
```

### 6. Logging Standards

#### Required Log Entries:
- **Transaction Start**: `LEVEL_DEBUG` when transaction begins
- **Transaction Success**: `LEVEL_INFO` when transaction commits
- **Transaction Failure**: `LEVEL_ERROR` when transaction rolls back
- **Performance**: `LEVEL_WARNING` for transactions taking >1 second

#### Logging Pattern:
```php
$startTime = microtime(true);
$transactionId = uniqid('txn_', true);

flog(LEVEL_DEBUG, "Transaction {$transactionId} starting: {$operation_name}", 'transaction');

try {
    // ... transaction operations ...
    
    $duration = round((microtime(true) - $startTime) * 1000, 2);
    flog(LEVEL_INFO, "Transaction {$transactionId} committed in {$duration}ms", 'transaction');
    
} catch (Exception $e) {
    $duration = round((microtime(true) - $startTime) * 1000, 2);
    flog(LEVEL_ERROR, "Transaction {$transactionId} failed after {$duration}ms: " . $e->getMessage(), 'transaction');
    throw $e;
}
```

## Performance Standards

### 7. Transaction Performance Guidelines

#### Timing Thresholds:
- **Fast**: < 100ms (typical for simple operations)
- **Normal**: 100ms - 1000ms (acceptable for complex operations)
- **Slow**: > 1000ms (requires investigation and optimization)
- **Critical**: > 5000ms (unacceptable - must be fixed)

#### Performance Monitoring:
```php
// Use transaction helper for automatic performance tracking
$result = executeInTransaction(function($db) {
    // Your operations here
}, [], 3, 100); // 3 retries, 100ms base delay

// Or manual performance tracking
logTransactionPerformance('user_profile_update', $startTime, $affectedRows, 1000);
```

### 8. Deadlock Handling

#### Automatic Retry Pattern:
```php
// Using transaction helper (recommended)
$result = executeInTransaction($operation, [], 3); // Auto-retry deadlocks up to 3 times

// Manual retry pattern
$maxRetries = 3;
for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
    try {
        // ... transaction operations ...
        break; // Success, exit retry loop
        
    } catch (Exception $e) {
        if ($attempt < $maxRetries && isRetryableError($e)) {
            usleep(100000 * $attempt); // Exponential backoff
            continue;
        }
        throw $e; // Max retries exceeded or non-retryable error
    }
}
```

## Batch Processing Standards

### 9. Large Dataset Transactions

#### Batch Size Guidelines:
- **Small Batches**: 10-50 records (for complex operations)
- **Medium Batches**: 100-500 records (for standard operations)
- **Large Batches**: 1000+ records (for simple operations only)

#### Batch Processing Pattern:
```php
$stats = executeBatchInTransaction(
    $largeDataset,
    function($db, $batchData, $batchNum) {
        foreach ($batchData as $item) {
            $stmt = $db->prepare("INSERT INTO table (col1, col2) VALUES (?, ?)");
            $stmt->execute([$item['col1'], $item['col2']]);
        }
        return count($batchData);
    },
    100, // Batch size
    'data_import' // Operation name for logging
);

echo "Processed {$stats['processed_items']}/{$stats['total_items']} items "
   . "({$stats['success_rate']}% success rate)";
```

## Testing Standards

### 10. Required Test Scenarios

#### Transaction Success Tests:
- Verify all operations commit together
- Confirm data integrity after commit
- Validate business logic enforcement

#### Transaction Failure Tests:
- Force failure at each step and verify rollback
- Confirm no partial data remains after rollback
- Validate error messages and logging

#### Concurrent Access Tests:
- Test multiple simultaneous transactions
- Verify deadlock detection and retry
- Confirm data consistency under load

#### Performance Tests:
- Measure transaction duration under normal load
- Test behavior with large datasets
- Verify timeout handling

## Code Review Checklist

### 11. Pre-Deployment Validation

#### Required Checks:
- [ ] Transaction boundaries clearly defined
- [ ] All database operations within transaction scope
- [ ] Comprehensive error handling with rollback
- [ ] Input validation before transaction start
- [ ] Result validation after each operation
- [ ] Appropriate logging at all stages
- [ ] Performance monitoring implemented
- [ ] Deadlock retry logic (where applicable)
- [ ] Unit tests cover success and failure scenarios
- [ ] Integration tests validate data consistency

#### Performance Checks:
- [ ] Transaction duration < 1000ms for typical operations
- [ ] Batch processing for large datasets
- [ ] Minimal lock scope and duration
- [ ] No unnecessary SELECT FOR UPDATE locks
- [ ] Proper indexes on transaction-critical columns

## Migration and Deployment

### 12. Rolling Out Transaction Safety

#### Phase 1: Critical Operations (Priority 1)
- Multi-table operations affecting user data
- Financial/billing transactions
- Security-related operations
- Data migration scripts

#### Phase 2: Standard Operations (Priority 2)
- User preferences and settings
- Content management operations
- Background processing jobs
- Analytics and reporting

#### Phase 3: Infrastructure (Priority 3)
- Logging and monitoring systems
- Cache management
- Non-critical batch operations
- Development utilities

#### Deployment Checklist:
- [ ] Backup procedures verified
- [ ] Rollback procedures tested
- [ ] Performance baselines established
- [ ] Monitoring alerts configured
- [ ] Emergency procedures documented

## Troubleshooting Guide

### 13. Common Issues and Solutions

#### Deadlock Errors (Error 1213):
- **Cause**: Two transactions waiting for each other's locks
- **Solution**: Implement retry logic with exponential backoff
- **Prevention**: Always access tables in consistent order

#### Lock Timeout (Error 1205):
- **Cause**: Transaction held locks too long
- **Solution**: Reduce transaction scope, add retry logic
- **Prevention**: Keep transactions short, avoid user interaction

#### Connection Lost During Transaction:
- **Cause**: Database connection dropped mid-transaction  
- **Solution**: Reconnect and retry entire operation
- **Prevention**: Use connection pooling, monitor connection health

#### Performance Degradation:
- **Cause**: Transaction overhead, lock contention
- **Solution**: Optimize queries, reduce transaction scope
- **Prevention**: Regular performance monitoring, proper indexing

---

## Summary

Following these standards ensures:
- **Data Integrity**: No partial writes or inconsistent states
- **System Reliability**: Graceful handling of failures and errors
- **Performance**: Optimal transaction management with minimal overhead
- **Maintainability**: Consistent patterns across the entire codebase
- **Monitoring**: Complete visibility into transaction health and performance

**Remember**: Every multi-step database operation MUST use transaction safety. There are no exceptions.

---
**Document Version**: 1.0  
**Last Updated**: 2025-08-27  
**Next Review**: 2025-09-27