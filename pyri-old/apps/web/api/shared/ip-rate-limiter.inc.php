<?php
/**
 * IP-based Rate Limiting System
 * 
 * Provides rate limiting based on IP addresses for unauthenticated endpoints
 * Prevents DDoS attacks and abuse from anonymous users
 */

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/db.inc.php';
require_once __DIR__ . '/logging.inc.php';

class IpRateLimiter {
    private $pdo;
    private $cleanupProbability = 0.01; // 1% chance to cleanup on each request
    
    public function __construct() {
        $this->pdo = getDbConnection();
        
        // Randomly cleanup old entries
        if (mt_rand(1, 100) <= $this->cleanupProbability * 100) {
            $this->cleanup();
        }
    }
    
    /**
     * Check if IP has exceeded rate limit
     * 
     * @param string $ipAddress IP address to check
     * @param string $endpoint Endpoint being accessed
     * @param int $maxRequests Maximum requests allowed
     * @param int $windowSeconds Time window in seconds
     * @param bool $blockOnExceed Whether to block IP when limit exceeded
     * @return bool True if within limit, false if exceeded
     * @throws Exception If IP is blocked
     */
    public function checkLimit(string $ipAddress, string $endpoint, int $maxRequests = 10, int $windowSeconds = 3600, bool $blockOnExceed = true): bool {
        // Check if IP is currently blocked
        if ($this->isBlocked($ipAddress, $endpoint)) {
            flog(LEVEL_WARNING, "Blocked IP attempted access: $ipAddress to $endpoint", 'security');
            throw new Exception('Too many requests. Please try again later.');
        }
        
        // Get current request count
        $count = $this->getRequestCount($ipAddress, $endpoint, $windowSeconds);
        
        // Increment counter
        $this->incrementCounter($ipAddress, $endpoint);
        
        // Check if limit exceeded
        if ($count >= $maxRequests) {
            flog(LEVEL_WARNING, "Rate limit exceeded for IP $ipAddress on $endpoint: $count/$maxRequests requests", 'security');
            
            if ($blockOnExceed) {
                // Block IP for extended period (exponential backoff)
                $blockMinutes = min(60 * pow(2, floor($count / $maxRequests) - 1), 1440); // Max 24 hours
                $this->blockIp($ipAddress, $endpoint, $blockMinutes);
                throw new Exception("Rate limit exceeded. Blocked for $blockMinutes minutes.");
            }
            
            return false;
        }
        
        return true;
    }
    
    /**
     * Get request count for IP within time window
     */
    private function getRequestCount(string $ipAddress, string $endpoint, int $windowSeconds): int {
        $stmt = $this->pdo->prepare("
            SELECT request_count 
            FROM ip_rate_limits 
            WHERE ip_address = ? 
            AND endpoint = ? 
            AND last_request > DATE_SUB(NOW(), INTERVAL ? SECOND)
        ");
        
        $stmt->execute([$ipAddress, $endpoint, $windowSeconds]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return $result ? (int)$result['request_count'] : 0;
    }
    
    /**
     * Increment request counter for IP
     */
    private function incrementCounter(string $ipAddress, string $endpoint): void {
        $stmt = $this->pdo->prepare("
            INSERT INTO ip_rate_limits (ip_address, endpoint, request_count, first_request, last_request)
            VALUES (?, ?, 1, NOW(), NOW())
            ON DUPLICATE KEY UPDATE 
                request_count = request_count + 1,
                last_request = NOW()
        ");
        
        $stmt->execute([$ipAddress, $endpoint]);
    }
    
    /**
     * Check if IP is blocked
     */
    private function isBlocked(string $ipAddress, string $endpoint): bool {
        $stmt = $this->pdo->prepare("
            SELECT blocked_until 
            FROM ip_rate_limits 
            WHERE ip_address = ? 
            AND endpoint = ? 
            AND blocked_until IS NOT NULL 
            AND blocked_until > NOW()
        ");
        
        $stmt->execute([$ipAddress, $endpoint]);
        return $stmt->fetch() !== false;
    }
    
    /**
     * Block an IP address for specified minutes
     */
    private function blockIp(string $ipAddress, string $endpoint, int $minutes): void {
        $stmt = $this->pdo->prepare("
            UPDATE ip_rate_limits 
            SET blocked_until = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                block_count = COALESCE(block_count, 0) + 1
            WHERE ip_address = ? AND endpoint = ?
        ");
        
        $stmt->execute([$minutes, $ipAddress, $endpoint]);
        
        flog(LEVEL_WARNING, "IP $ipAddress blocked for $minutes minutes on endpoint $endpoint", 'security');
    }
    
    /**
     * Reset rate limit for an IP (admin function)
     */
    public function resetLimit(string $ipAddress, string $endpoint = null): void {
        if ($endpoint) {
            $stmt = $this->pdo->prepare("
                UPDATE ip_rate_limits 
                SET request_count = 0, blocked_until = NULL 
                WHERE ip_address = ? AND endpoint = ?
            ");
            $stmt->execute([$ipAddress, $endpoint]);
        } else {
            $stmt = $this->pdo->prepare("
                UPDATE ip_rate_limits 
                SET request_count = 0, blocked_until = NULL 
                WHERE ip_address = ?
            ");
            $stmt->execute([$ipAddress]);
        }
        
        flog(LEVEL_INFO, "Rate limit reset for IP $ipAddress" . ($endpoint ? " on $endpoint" : ""), 'admin');
    }
    
    /**
     * Clean up old entries to prevent table bloat
     */
    private function cleanup(): void {
        try {
            // Remove entries older than 7 days with no blocks
            $stmt = $this->pdo->prepare("
                DELETE FROM ip_rate_limits 
                WHERE last_request < DATE_SUB(NOW(), INTERVAL 7 DAY)
                AND (blocked_until IS NULL OR blocked_until < NOW())
            ");
            
            $stmt->execute();
            $deleted = $stmt->rowCount();
            
            if ($deleted > 0) {
                flog(LEVEL_DEBUG, "Cleaned up $deleted old rate limit entries", 'maintenance');
            }
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Rate limit cleanup failed: " . $e->getMessage(), 'maintenance');
        }
    }
    
    /**
     * Get statistics for monitoring (admin function)
     */
    public function getStats(): array {
        $stats = [];
        
        // Currently blocked IPs
        $stmt = $this->pdo->query("
            SELECT COUNT(*) as blocked_count 
            FROM ip_rate_limits 
            WHERE blocked_until > NOW()
        ");
        $stats['blocked_ips'] = $stmt->fetch(PDO::FETCH_ASSOC)['blocked_count'];
        
        // Top offenders
        $stmt = $this->pdo->query("
            SELECT ip_address, endpoint, request_count, block_count 
            FROM ip_rate_limits 
            WHERE last_request > DATE_SUB(NOW(), INTERVAL 1 DAY)
            ORDER BY request_count DESC 
            LIMIT 10
        ");
        $stats['top_offenders'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Recent blocks
        $stmt = $this->pdo->query("
            SELECT ip_address, endpoint, blocked_until 
            FROM ip_rate_limits 
            WHERE blocked_until > NOW()
            ORDER BY blocked_until DESC 
            LIMIT 10
        ");
        $stats['recent_blocks'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    }
}

/**
 * Helper function for quick rate limit check
 */
function checkIpRateLimit(string $endpoint, int $maxRequests = 10, int $windowSeconds = 3600): bool {
    $limiter = new IpRateLimiter();
    $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '0.0.0.0';
    
    try {
        return $limiter->checkLimit($ip, $endpoint, $maxRequests, $windowSeconds);
    } catch (Exception $e) {
        // Rate limit exceeded - return error response
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'error' => 'Too many requests',
            'message' => $e->getMessage()
        ]);
        exit;
    }
}
?>