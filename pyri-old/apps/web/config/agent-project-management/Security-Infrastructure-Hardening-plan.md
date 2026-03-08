# Security Infrastructure Hardening Implementation Plan

## Rolling Agent-Assisted Security Enhancement

This is a **rolling methodology document** for systematic security improvements using agent analysis. Rather than a numbered feature, this represents an ongoing approach to security hardening that can be applied iteratively as security issues are discovered through agent-assisted code analysis.

## Phase 1: Critical Security Fixes (P0 Priority) - 2-3 Days

### 1.1 Eliminate Hardcoded Credentials 
**Timeline**: Day 1  
**Priority**: P0 - CRITICAL

#### Database Credentials
- **Files**: `CLAUDE.md`, `docker-compose.yml`, `docker/php/docker-entrypoint.sh`
- **Action**: Move `pyri_root_pw` to environment variables
- **Implementation**:
  ```bash
  # Generate secure password
  DB_ROOT_PASSWORD=$(openssl rand -base64 32)
  
  # Update docker-compose.yml
  MYSQL_ROOT_PASSWORD: ${DB_ROOT_PASSWORD}
  
  # Update connection strings
  mysql -h localhost -P 3307 -u root -p${DB_ROOT_PASSWORD} pyri
  ```

#### AWS Cognito Credentials  
- **File**: `config/cognito.inc.php`
- **Action**: Move to environment variables
- **Implementation**:
  ```php
  define('COGNITO_USER_POOL_ID', getenv('COGNITO_USER_POOL_ID') ?: '');
  define('COGNITO_CLIENT_ID', getenv('COGNITO_CLIENT_ID') ?: '');
  define('COGNITO_REGION', getenv('COGNITO_REGION') ?: 'eu-north-1');
  ```

#### Environment Files Setup
- **Create**: `.env.development`, `.env.production`, `.env.local`
- **Add to**: `.gitignore` (ensure .env files never committed)
- **Validation**: Verify no credentials remain in tracked files

### 1.2 Fix Dangerous eval() Usage
**Timeline**: Day 1  
**Priority**: P0 - CRITICAL

- **File**: `config/environment-constants.php` line 88
- **Current Risk**: Remote code execution vulnerability
- **Implementation**:
  ```php
  // Replace dangerous eval() with safe mapping
  $errorReportingMap = [
      'E_ALL' => E_ALL,
      'E_ERROR' => E_ERROR,
      'E_WARNING' => E_WARNING,
      'E_PARSE' => E_PARSE,
      'E_NOTICE' => E_NOTICE,
      'E_ERROR|E_WARNING|E_PARSE' => E_ERROR | E_WARNING | E_PARSE
  ];
  $errorReportingValue = $errorReportingMap[$errorReportingValue] ?? (E_ERROR | E_WARNING | E_PARSE);
  ```

### 1.3 File Permission Security Hardening
**Timeline**: Day 1  
**Priority**: P0 - CRITICAL

- **Files**: `config/config.inc.php` lines 82, 118, 186
- **Current Risk**: World-writable files (0777)
- **Implementation**:
  ```php
  // Secure log files
  chmod($logFile, 0640);  // Owner read/write, group read only
  
  // Secure user directories  
  chmod($userDir, 0750);  // Owner full, group read/execute only
  
  // Set secure umask for all file operations
  umask(0027);
  ```

## Phase 2: Infrastructure Stability (P1 Priority) - 3-4 Days

### 2.1 Fix Broken Test Infrastructure
**Timeline**: Day 2-3  
**Priority**: P1 - HIGH

#### Session Management Issues
- **Problem**: Headers already sent conflicts in tests
- **Files**: All authentication test files
- **Implementation**:
  ```php
  // Add to tests/bootstrap.php
  if (!headers_sent()) {
      ob_start();
  }
  
  // Update AuthMiddleware for test compatibility
  public static function startSessionSafely() {
      if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
          session_start();
          return true;
      }
      return false;
  }
  ```

#### Database Chat History Initialization
- **Problem**: DatabaseChatHistory.php line 137 failures
- **Investigation**: Check table existence and permissions
- **Implementation**:
  ```php
  // Add migration validation
  public function validateTables() {
      $tables = ['chat_conversations', 'chat_messages'];
      foreach ($tables as $table) {
          $exists = $this->db->query("SHOW TABLES LIKE '$table'")->num_rows > 0;
          if (!$exists) {
              throw new Exception("Required table $table does not exist");
          }
      }
  }
  ```

#### Fix All Test Failures
- **CognitoTokenVerifierTest**: 11/12 tests - fix expectation mismatch
- **CognitoAuthTestAPITest**: 0/9 tests - fix session conflicts  
- **PyriChatAgent**: 0/2 tests - fix database initialization
- **Target**: 100% test pass rate

### 2.2 Resolve API Integration Issues
**Timeline**: Day 3-4  
**Priority**: P1 - HIGH

#### API 500 Error Resolution
- **Investigation**: Check Apache error logs, PHP errors
- **Files**: `api/library---.php` and related endpoints
- **Implementation**:
  ```php
  // Add comprehensive error logging
  set_error_handler(function($severity, $message, $file, $line) {
      flog(LEVEL_ERROR, "PHP Error: $message in $file:$line", 'api');
  });
  
  // Add API health check endpoint
  // GET /api/health
  ```

#### Performance Issue Investigation  
- **Problem**: Reading interface timeout
- **Investigation**: Check for infinite loops, heavy database queries
- **Implementation**: Add query profiling and timeout monitoring

### 2.3 Enhanced Session Security
**Timeline**: Day 4  
**Priority**: P1 - HIGH

#### Session Hijacking Prevention
- **File**: `api/shared/auth-middleware.inc.php`
- **Implementation**:
  ```php
  public static function invalidateSession() {
      session_regenerate_id(true);
      $_SESSION = array();
      
      if (ini_get("session.use_cookies")) {
          $params = session_get_cookie_params();
          setcookie(session_name(), '', time() - 42000,
              $params["path"], $params["domain"],
              $params["secure"], $params["httponly"]);
      }
      
      session_destroy();
      session_start();
  }
  ```

## Phase 3: Security Enhancements (P2 Priority) - 2-3 Days

### 3.1 Security Headers Implementation
**Timeline**: Day 5  
**Priority**: P2 - MEDIUM

- **Implementation**: Create security headers middleware
  ```php
  class SecurityHeaders {
      public static function apply() {
          header('X-Frame-Options: DENY');
          header('X-Content-Type-Options: nosniff');
          header('X-XSS-Protection: 1; mode=block');
          header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
          header('Referrer-Policy: strict-origin-when-cross-origin');
          header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\'');
      }
  }
  ```

### 3.2 Rate Limiting System
**Timeline**: Day 5-6  
**Priority**: P2 - MEDIUM

- **Implementation**: Authentication rate limiting
  ```php
  class RateLimiter {
      public static function checkAuthAttempts($identifier) {
          $key = "auth_attempts:$identifier";
          $attempts = apcu_fetch($key) ?: 0;
          
          if ($attempts >= 10) {
              throw new Exception('Too many authentication attempts');
          }
          
          apcu_store($key, $attempts + 1, 300); // 5 minute window
      }
  }
  ```

### 3.3 Security Monitoring & Alerting
**Timeline**: Day 6-7  
**Priority**: P2 - MEDIUM

#### Enhanced Security Logging
- **Implementation**:
  ```php
  class SecurityMonitor {
      public static function logSecurityEvent($event, $severity, $details = []) {
          $logData = [
              'timestamp' => date('c'),
              'event' => $event,
              'severity' => $severity,
              'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
              'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
              'details' => $details
          ];
          
          flog(LEVEL_WARNING, json_encode($logData), 'security');
          
          // Alert on critical events
          if ($severity === 'critical') {
              // Implement alerting mechanism
          }
      }
  }
  ```

### 3.4 Additional Security Measures
**Timeline**: Day 7  
**Priority**: P2-P3

#### JWKS Cache Security
- **Move cache outside web root**: Use `sys_get_temp_dir()`
- **Add cache validation**: Verify JWKS integrity

#### Test Authentication IP Restrictions
- **Add IP whitelist**: Restrict to localhost/Docker IPs only
- **Implementation**:
  ```php
  private static function isAllowedTestIP() {
      $allowedIPs = ['127.0.0.1', '::1', '172.17.0.1', '172.18.0.1'];
      $clientIP = $_SERVER['REMOTE_ADDR'] ?? '';
      return in_array($clientIP, $allowedIPs, true);
  }
  ```

## Validation & Testing Plan

### Phase 1 Validation
- [ ] Scan codebase for remaining hardcoded credentials
- [ ] Verify eval() elimination with static analysis
- [ ] Test file permission changes don't break functionality
- [ ] Confirm environment variable system works

### Phase 2 Validation  
- [ ] All authentication tests pass (100% success rate)
- [ ] API endpoints return 200/proper status codes
- [ ] No 500 errors in production-like environment
- [ ] Session security improvements verified

### Phase 3 Validation
- [ ] Security headers present on all responses
- [ ] Rate limiting triggers correctly under load
- [ ] Security monitoring captures events
- [ ] Performance impact assessment

## Security Checklist

### Pre-Production Deployment
- [ ] No credentials in source code (git log scan)
- [ ] All tests passing in CI/CD pipeline  
- [ ] Security headers configured
- [ ] Rate limiting active
- [ ] Monitoring and alerting operational
- [ ] File permissions audit complete
- [ ] Penetration testing completed

### Monitoring Setup
- [ ] Security event dashboard
- [ ] Failed authentication attempt alerts
- [ ] File permission monitoring
- [ ] API error rate monitoring
- [ ] Performance impact tracking

## Risk Mitigation

### Deployment Strategy
1. **Staging Environment**: Test all changes thoroughly
2. **Blue-Green Deployment**: Zero-downtime updates
3. **Rollback Plan**: Quick revert capability
4. **Monitoring**: Real-time health checks during deployment

### Emergency Response
1. **Incident Response Plan**: Clear escalation procedures
2. **Security Contact**: 24/7 security team availability  
3. **Backup Plans**: Multiple rollback options
4. **Communication Plan**: User notification procedures

This comprehensive plan addresses all critical security vulnerabilities while maintaining system stability and functionality.

## Rolling Implementation Notes

This plan serves as a **template for agent-driven security improvements**:
- Can be applied when agents discover security vulnerabilities during feature development
- Phases can be executed independently based on priority and available time
- Serves as a checklist for systematic security hardening
- Can be updated and evolved as new security patterns are identified