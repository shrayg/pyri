<?php

/**
 * ResourceAccessControl - Data protection and access control for user resources
 * 
 * This component provides:
 * - Resource-level authorization (books, notes, embeddings)  
 * - Data isolation between users
 * - Audit logging for security monitoring
 * - Rate limiting for API protection
 * - Search parameter validation
 */
class ResourceAccessControl
{
    private PDO $db;
    private array $rateLimitCache = [];
    
    public function __construct()
    {
        require_once __DIR__ . '/../../api/shared/db.inc.php';
        $this->db = getDbConnection();
    }
    
    
    /**
     * Check if user has access to a specific book
     * 
     * @param int $userId User ID
     * @param int $bookId Book ID
     * @return bool True if user has access
     */
    public function canAccessBook(int $userId, int $bookId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM user_book_access uba
            INNER JOIN books b ON uba.book_id = b.id
            WHERE uba.user_id = ? AND uba.book_id = ?
        ");
        $stmt->execute([$userId, $bookId]);
        
        return $stmt->fetchColumn() !== false;
    }
    
    /**
     * Check if user has access to a specific note
     *
     * @param int $userId User ID
     * @param int $noteId Note ID
     * @return bool True if user has access
     */
    public function canAccessNote(int $userId, int $noteId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM user_notes
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$noteId, $userId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Check if user has access to a specific writing project
     *
     * @param int $userId User ID
     * @param int $writingId Writing project ID
     * @return bool True if user has access
     */
    public function canAccessWritingProject(int $userId, int $writingId): bool
    {
        $stmt = $this->db->prepare("
            SELECT 1 FROM writing_projects
            WHERE id = ? AND user_id = ? AND deleted_at IS NULL
        ");
        $stmt->execute([$writingId, $userId]);

        return $stmt->fetchColumn() !== false;
    }
    
    /**
     * Get list of book IDs user has access to
     * 
     * @param int $userId User ID
     * @param array $requestedBookIds Optional filter by specific book IDs
     * @return array Array of accessible book IDs
     */
    public function getAccessibleBooks(int $userId, array $requestedBookIds = []): array
    {
        $sql = "
            SELECT DISTINCT b.id 
            FROM user_book_access uba
            INNER JOIN books b ON uba.book_id = b.id
            WHERE uba.user_id = ?
        ";
        $params = [$userId];
        
        if (!empty($requestedBookIds)) {
            $placeholders = str_repeat('?,', count($requestedBookIds) - 1) . '?';
            $sql .= " AND b.id IN ($placeholders)";
            $params = array_merge($params, $requestedBookIds);
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    
    /**
     * Validate search parameters and apply access control
     * 
     * @param array $searchParams Search parameters from API request
     * @param int $userId Authenticated user ID
     * @return array Validated and filtered search parameters
     * @throws Exception If validation fails
     */
    public function validateSearchAccess(array $searchParams, int $userId): array
    {
        $validated = [
            'user_id' => $userId,
            'query' => '',
            'search_type' => 'hybrid',
            'limit' => 10,
            'threshold' => 0.7,
            'book_ids' => []
        ];
        
        // Validate query
        if (empty($searchParams['query']) || !is_string($searchParams['query'])) {
            throw new Exception('Query parameter is required and must be a string');
        }
        $validated['query'] = trim($searchParams['query']);
        
        if (strlen($validated['query']) < 2) {
            throw new Exception('Query must be at least 2 characters long');
        }
        
        if (strlen($validated['query']) > 500) {
            throw new Exception('Query cannot exceed 500 characters');
        }
        
        // Validate search type
        $validTypes = ['books', 'notes', 'hybrid'];
        if (isset($searchParams['search_type']) && in_array($searchParams['search_type'], $validTypes)) {
            $validated['search_type'] = $searchParams['search_type'];
        }
        
        // Validate limit
        if (isset($searchParams['limit'])) {
            $limit = intval($searchParams['limit']);
            $validated['limit'] = max(1, min(100, $limit)); // Between 1-100
        }
        
        // Validate threshold
        if (isset($searchParams['threshold'])) {
            $threshold = floatval($searchParams['threshold']);
            $validated['threshold'] = max(0.0, min(1.0, $threshold)); // Between 0-1
        }
        
        // Validate and filter book IDs by user access
        if (isset($searchParams['book_ids']) && is_array($searchParams['book_ids'])) {
            $requestedBookIds = array_filter(array_map('intval', $searchParams['book_ids']));
            $validated['book_ids'] = $this->getAccessibleBooks($userId, $requestedBookIds);
        }
        
        return $validated;
    }
    
    /**
     * Apply rate limiting for API requests
     * 
     * @param int $userId User ID
     * @param string $action Action type (search, similar, stats)
     * @param int $limitPerHour Maximum requests per hour
     * @throws Exception If rate limit exceeded
     */
    public function checkRateLimit(int $userId, string $action, int $limitPerHour = 1000): void
    {
        $cacheKey = "rate_limit_{$userId}_{$action}";
        $currentHour = date('Y-m-d H');
        $fullCacheKey = $cacheKey . '_' . $currentHour;
        
        // Get current count from cache or database
        $currentCount = $this->getRateLimitCount($userId, $action, $currentHour);
        
        if ($currentCount >= $limitPerHour) {
            $this->logSecurityEvent($userId, 'rate_limit_exceeded', [
                'action' => $action,
                'limit' => $limitPerHour,
                'current_count' => $currentCount
            ]);
            
            throw new Exception("Rate limit exceeded. Maximum $limitPerHour requests per hour for $action");
        }
        
        // Increment counter
        $this->incrementRateLimitCount($userId, $action, $currentHour);
    }
    
    /**
     * Get current rate limit count for user/action/hour
     */
    private function getRateLimitCount(int $userId, string $action, string $hour): int
    {
        $stmt = $this->db->prepare("
            SELECT request_count 
            FROM api_rate_limits 
            WHERE user_id = ? AND action_type = ? AND hour_period = ?
        ");
        $stmt->execute([$userId, $action, $hour]);
        
        return (int)($stmt->fetchColumn() ?: 0);
    }
    
    /**
     * Increment rate limit count
     */
    private function incrementRateLimitCount(int $userId, string $action, string $hour): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO api_rate_limits (user_id, action_type, hour_period, request_count, created_at)
            VALUES (?, ?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE 
                request_count = request_count + 1,
                updated_at = NOW()
        ");
        $stmt->execute([$userId, $action, $hour]);
    }
    
    /**
     * Log security-related events for monitoring
     * 
     * @param int $userId User ID
     * @param string $event Event type
     * @param array $details Additional event details
     */
    public function logSecurityEvent(int $userId, string $event, array $details = []): void
    {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO security_audit_logs (
                    user_id, event_type, event_details, ip_address, 
                    user_agent, created_at
                ) VALUES (?, ?, ?, ?, ?, NOW())
            ");
            
            $stmt->execute([
                $userId,
                $event,
                json_encode($details),
                $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);
        } catch (Exception $e) {
            // Log to error log but don't fail the main operation
            flog(LEVEL_ERROR, "Failed to log security event: " . $e->getMessage());
        }
    }
    
    
    /**
     * Validate data export permissions
     * 
     * @param int $userId User ID
     * @param string $dataType Type of data to export
     * @param array $resourceIds Specific resource IDs
     * @return bool True if export is allowed
     */
    public function canExportData(int $userId, string $dataType, array $resourceIds = []): bool
    {
        // Validate resource access based on data type
        switch ($dataType) {
            case 'embeddings':
            case 'book_chunks':
                if (!empty($resourceIds)) {
                    foreach ($resourceIds as $bookId) {
                        if (!$this->canAccessBook($userId, $bookId)) {
                            return false;
                        }
                    }
                }
                break;
                
            case 'notes':
                if (!empty($resourceIds)) {
                    foreach ($resourceIds as $noteId) {
                        if (!$this->canAccessNote($userId, $noteId)) {
                            return false;
                        }
                    }
                }
                break;
                
            default:
                return false; // Unknown data type
        }
        
        // Log export request for audit
        $this->logSecurityEvent($userId, 'data_export_request', [
            'data_type' => $dataType,
            'resource_count' => count($resourceIds)
        ]);
        
        return true;
    }
    
    /**
     * Get user's data access summary for transparency
     * 
     * @param int $userId User ID
     * @return array Summary of user's accessible data
     */
    public function getDataAccessSummary(int $userId): array
    {
        
        // Book access summary
        $stmt = $this->db->prepare("
            SELECT COUNT(DISTINCT b.id) as book_count,
                   COUNT(DISTINCT bv.id) as chunk_count
            FROM user_book_access uba
            INNER JOIN books b ON uba.book_id = b.id
            LEFT JOIN book_vectors bv ON b.id = bv.book_id
            WHERE uba.user_id = ?
        ");
        $stmt->execute([$userId]);
        $bookSummary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Note access summary
        $stmt = $this->db->prepare("
            SELECT COUNT(DISTINCT n.id) as note_count,
                   COUNT(DISTINCT nv.id) as note_embedding_count
            FROM user_notes n
            LEFT JOIN user_note_vectors nv ON n.id = nv.user_note_id
            WHERE n.user_id = ?
        ");
        $stmt->execute([$userId]);
        $noteSummary = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'user_id' => $userId,
            'books' => [
                'accessible_books' => (int)$bookSummary['book_count'],
                'searchable_chunks' => (int)$bookSummary['chunk_count']
            ],
            'notes' => [
                'accessible_notes' => (int)$noteSummary['note_count'],
                'searchable_notes' => (int)$noteSummary['note_embedding_count']
            ],
            'last_updated' => date('Y-m-d H:i:s')
        ];
    }
}