# Feature 036 Implementation Plan: Database Transaction Safety

## Analysis Summary

**Codebase Analysis Results:**
- Total API endpoints and console scripts: **677 files**
- Files currently using transactions: **16 files** (2.4% coverage)
- Files with database modifications: **66 files** with 246+ operations
- **CRITICAL GAP**: 50+ files performing multi-step operations without transaction protection

## Phase 1: Critical High-Risk Operations (Week 1)

### 1.1 Multi-Table Operations (Priority: CRITICAL)
**Target Files:**
```
/api/reading-interface---.php              - 16 DB operations, notes/highlights/progress
/api/writing-workspace---content.php       - Multi-table content management
/api/settings-user-profile-preferences---  - 12 operations, user settings cascade
/api/research-creator---.php               - 4 operations, project/content creation
/api/_chat_conversation.php                - 5 operations, chat/PKG integration
```

**Implementation Pattern:**
```php
// Standard transaction wrapper
try {
    $db->beginTransaction();
    
    // Multiple related operations
    $stmt1 = $db->prepare("INSERT/UPDATE operation 1");
    $stmt1->execute($params1);
    
    $stmt2 = $db->prepare("INSERT/UPDATE operation 2");
    $stmt2->execute($params2);
    
    $db->commit();
    flog(LEVEL_DEBUG, "Transaction completed: operation_name");
    
} catch (Exception $e) {
    $db->rollback();
    flog(LEVEL_ERROR, "Transaction failed: " . $e->getMessage());
    throw $e;
}
```

### 1.2 Critical Console Scripts (Priority: HIGH)
**Target Files:**
```
/console/cleanup_duplicates.php             - 7 operations, data integrity critical
/console/cleanup_author_duplicates.php      - 7 operations, referential integrity
/console/generate_book_embeddings.php       - Batch processing, needs chunking
```

**Batch Transaction Pattern:**
```php
$batchSize = 1000;
$processed = 0;

try {
    while ($batch = getBatch($offset, $batchSize)) {
        $db->beginTransaction();
        
        foreach ($batch as $item) {
            // Process individual item
            $stmt->execute([$item]);
            $processed++;
        }
        
        $db->commit();
        flog(LEVEL_INFO, "Processed batch: $processed records");
        
        $offset += $batchSize;
    }
} catch (Exception $e) {
    $db->rollback();
    flog(LEVEL_ERROR, "Batch processing failed at record $processed: " . $e->getMessage());
    throw $e;
}
```

## Phase 2: Standard Multi-Step Operations (Week 2)

### 2.1 User Management & Settings
**Target Files:**
```
/api/admin-user-management---.php           - 4 operations, user lifecycle
/api/cognitive-domain-preferences---.php    - 2 operations, preference management
/api/personal-goal-setup---.php             - 5 operations, goal/milestone creation
/api/ai-companion-setup---.php              - 2 operations, AI configuration
/api/onboarding---.php                      - 2 operations, user initialization
```

### 2.2 Content Management
**Target Files:**
```
/api/library---.php                         - 5 operations, book/collection management
/api/library---book-request.php             - 2 operations, request processing
/api/_book-info.php                         - 1 operation, metadata updates
```

### 2.3 Background Processing
**Target Files:**
```
/components/BookContentParser.php            - 14 operations, parsing pipeline
/components/pkg/PersonalKnowledgeGraph.php  - 4 operations, knowledge updates
/components/queue/BackgroundJobQueue.php    - 1 operation, job processing
```

## Phase 3: Console Scripts & Utilities (Week 3)

### 3.1 Data Migration & Seeding
**Target Files:**
```
/console/seed_usage_analytics_dev.php       - 2 operations, analytics data
/console/seed_ai_performance_metrics_dev.php - 1 operation, metrics data
/console/generate_note_embeddings.php       - 1 operation, embedding generation
```

### 3.2 Component Classes
**Target Files:**
```
/components/ai/ConfigurableAgent.php         - 2 operations, agent management
/components/ai/DatabaseChatHistory.php       - 7 operations, chat persistence
/components/ai/SpecializedAgentManager.php   - 2 operations, agent coordination
```

## Implementation Standards

### Transaction Helper Functions
```php
/**
 * Execute multiple operations in a transaction
 * @param PDO $db Database connection
 * @param callable $operations Function containing operations to execute
 * @param string $operationName Name for logging
 * @return mixed Result from operations function
 */
function executeInTransaction($db, $operations, $operationName = 'database_operation') {
    try {
        $db->beginTransaction();
        flog(LEVEL_DEBUG, "Transaction started: $operationName");
        
        $result = $operations($db);
        
        $db->commit();
        flog(LEVEL_DEBUG, "Transaction committed: $operationName");
        
        return $result;
        
    } catch (Exception $e) {
        $db->rollback();
        flog(LEVEL_ERROR, "Transaction rolled back: $operationName - " . $e->getMessage());
        throw $e;
    }
}
```

### Deadlock Retry Pattern
```php
function executeWithRetry($db, $operations, $maxRetries = 3, $operationName = 'operation') {
    $attempt = 1;
    
    while ($attempt <= $maxRetries) {
        try {
            return executeInTransaction($db, $operations, $operationName);
            
        } catch (PDOException $e) {
            if ($e->getCode() == '40001' && $attempt < $maxRetries) { // Deadlock
                flog(LEVEL_WARNING, "Deadlock detected, retrying $operationName (attempt $attempt)");
                $attempt++;
                usleep(rand(100000, 500000)); // Random delay 100-500ms
                continue;
            }
            throw $e;
        }
    }
}
```

## Testing Strategy

### Unit Tests
```php
// Test transaction rollback behavior
public function testTransactionRollbackOnError() {
    $mockDb = $this->createMockDatabase();
    $mockDb->expects($this->once())->method('rollback');
    
    $this->expectException(Exception::class);
    
    executeInTransaction($mockDb, function($db) {
        throw new Exception('Simulated error');
    });
}

// Test successful transaction commit
public function testTransactionCommitOnSuccess() {
    $mockDb = $this->createMockDatabase();
    $mockDb->expects($this->once())->method('commit');
    $mockDb->expects($this->never())->method('rollback');
    
    $result = executeInTransaction($mockDb, function($db) {
        return 'success';
    });
    
    $this->assertEquals('success', $result);
}
```

### Integration Tests
- Multi-step operations with simulated failures
- Concurrent access scenarios
- Performance impact measurement

## Validation Checklist

### Code Review Requirements
- [ ] All multi-step operations wrapped in transactions
- [ ] Proper error handling with rollback
- [ ] Appropriate batch sizes for bulk operations
- [ ] Transaction logging implemented
- [ ] Deadlock retry logic where applicable

### Performance Validation
- [ ] Transaction duration < 100ms for API endpoints
- [ ] Batch operations process > 500 records/second
- [ ] No significant increase in database connection usage
- [ ] Lock contention minimized

### Security Considerations
- [ ] No sensitive data in transaction logs
- [ ] Proper isolation levels for concurrent access
- [ ] SQL injection prevention maintained
- [ ] Error messages don't expose schema details

## Rollback Strategy

### Progressive Rollback
1. **Individual File Rollback**: Revert specific endpoints if issues arise
2. **Feature Flag**: Control transaction usage via configuration
3. **Database Monitoring**: Track transaction performance and failures
4. **Gradual Deployment**: Deploy by priority phases

### Emergency Procedures
- Database performance monitoring during rollout
- Immediate rollback triggers (>10% error rate increase)
- Communication plan for stakeholders
- Data integrity verification procedures

## Success Metrics

### Technical Metrics
- **Transaction Coverage**: >95% of multi-step operations
- **Error Rate**: <0.1% transaction failures
- **Performance**: <5% increase in average response time
- **Data Integrity**: Zero partial-write incidents

### Operational Metrics
- **Deployment Success**: All phases completed without major incidents
- **Team Adoption**: Developers follow new transaction patterns
- **Monitoring**: Transaction metrics integrated into dashboards
- **Documentation**: Updated coding standards and examples

---

**Implementation Timeline**: 3 weeks
**Resources Required**: 2 developers
**Risk Level**: Medium (with proper testing)
**Dependencies**: Database monitoring tools, staging environment