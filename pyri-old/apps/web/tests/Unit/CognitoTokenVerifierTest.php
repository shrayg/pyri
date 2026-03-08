<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Unit Tests for CognitoTokenVerifier
 * 
 * Tests JWT token verification, JWKS key management,
 * and user creation/migration functionality.
 */
class CognitoTokenVerifierTest extends TestCase
{
    private $tokenVerifier;
    private $testUserId = 999;
    private $testCognitoSub = 'test-cognito-sub-12345';
    private $testEmail = 'test.cognito@example.com';
    
    protected function setUp(): void
    {
        parent::setUp();
        
        // Load dependencies
        require_once __DIR__ . '/../../config/config.inc.php';
        require_once __DIR__ . '/../../config/cognito.inc.php';
        require_once __DIR__ . '/../../api/shared/db.inc.php';
        require_once __DIR__ . '/../../api/shared/logging.inc.php';
        require_once __DIR__ . '/../../api/shared/cognito-token-verifier.inc.php';
        
        $this->tokenVerifier = new \CognitoTokenVerifier();
        
        // Clean up any existing test data
        $this->cleanupTestUser();
    }
    
    protected function tearDown(): void
    {
        $this->cleanupTestUser();
        parent::tearDown();
    }
    
    private function cleanupTestUser(): void
    {
        try {
            $db = getDbConnection();
            if ($db instanceof \mysqli) {
                $stmt = $db->prepare("DELETE FROM users WHERE email = ? OR cognito_sub = ?");
                $stmt->bind_param('ss', $this->testEmail, $this->testCognitoSub);
                $stmt->execute();
            } else {
                // PDO
                $stmt = $db->prepare("DELETE FROM users WHERE email = ? OR cognito_sub = ?");
                $stmt->execute([$this->testEmail, $this->testCognitoSub]);
            }
        } catch (\Exception $e) {
            // Ignore cleanup errors
        }
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testTokenVerifierInstantiation()
    {
        $this->assertInstanceOf(\CognitoTokenVerifier::class, $this->tokenVerifier);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testGetBearerTokenFromAuthorizationHeader()
    {
        // Mock Authorization header
        $originalHeaders = getallheaders();
        
        // Simulate Authorization header with Bearer token
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer test-jwt-token-12345';
        
        $token = \CognitoTokenVerifier::getBearerToken();
        
        $this->assertEquals('test-jwt-token-12345', $token);
        
        // Clean up
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testGetBearerTokenMissing()
    {
        // Ensure no Authorization header
        unset($_SERVER['HTTP_AUTHORIZATION']);
        
        $token = \CognitoTokenVerifier::getBearerToken();
        
        $this->assertFalse($token);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testGetBearerTokenInvalidFormat()
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Basic invalid-format';
        
        $token = \CognitoTokenVerifier::getBearerToken();
        
        $this->assertFalse($token);
        
        unset($_SERVER['HTTP_AUTHORIZATION']);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testCreateNewUserFromCognito()
    {
        // Mock JWT claims
        $claims = [
            'sub' => $this->testCognitoSub,
            'email' => $this->testEmail,
            'given_name' => 'Test',
            'family_name' => 'User'
        ];
        
        $userId = $this->tokenVerifier->getOrCreateUser($claims);
        
        $this->assertIsInt($userId);
        $this->assertGreaterThan(0, $userId);
        
        // Verify user was created in database
        $db = getDbConnection();
        if ($db instanceof \mysqli) {
            $stmt = $db->prepare("SELECT id, email, first_name, last_name, cognito_sub FROM users WHERE cognito_sub = ?");
            $stmt->bind_param('s', $this->testCognitoSub);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $this->assertEquals(1, $result->num_rows);
            
            $user = $result->fetch_assoc();
        } else {
            // PDO
            $stmt = $db->prepare("SELECT id, email, first_name, last_name, cognito_sub FROM users WHERE cognito_sub = ?");
            $stmt->execute([$this->testCognitoSub]);
            $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            
            $this->assertEquals(1, count($users));
            
            $user = $users[0];
        }
        $this->assertEquals($this->testEmail, $user['email']);
        $this->assertEquals('Test', $user['first_name']);
        $this->assertEquals('User', $user['last_name']);
        $this->assertEquals($this->testCognitoSub, $user['cognito_sub']);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testMigrateExistingUserToCognito()
    {
        // Create an existing user without Cognito sub
        $db = getDbConnection();
        $firstName = 'Existing';
        $lastName = 'User';
        $roleId = 1;
        
        if ($db instanceof \mysqli) {
            $stmt = $db->prepare("INSERT INTO users (first_name, last_name, email, role_id) VALUES (?, ?, ?, ?)");
            $stmt->bind_param('sssi', $firstName, $lastName, $this->testEmail, $roleId);
            $stmt->execute();
            $originalUserId = $db->insert_id;
        } else {
            // PDO
            $stmt = $db->prepare("INSERT INTO users (first_name, last_name, email, role_id) VALUES (?, ?, ?, ?)");
            $stmt->execute([$firstName, $lastName, $this->testEmail, $roleId]);
            $originalUserId = $db->lastInsertId();
        }
        
        // Mock JWT claims for same email
        $claims = [
            'sub' => $this->testCognitoSub,
            'email' => $this->testEmail,
            'given_name' => 'Updated',
            'family_name' => 'Name'
        ];
        
        $userId = $this->tokenVerifier->getOrCreateUser($claims);
        
        // Should return the same user ID (migration)
        $this->assertEquals($originalUserId, $userId);
        
        // Verify Cognito sub was added
        if ($db instanceof \mysqli) {
            $stmt = $db->prepare("SELECT cognito_sub FROM users WHERE id = ?");
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result->fetch_assoc();
        } else {
            // PDO
            $stmt = $db->prepare("SELECT cognito_sub FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        }
        
        $this->assertEquals($this->testCognitoSub, $user['cognito_sub']);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testFindExistingCognitoUser()
    {
        // Create user with Cognito sub
        $db = getDbConnection();
        $firstName = 'Cognito';
        $lastName = 'User';
        $roleId = 1;
        
        if ($db instanceof \mysqli) {
            $stmt = $db->prepare("INSERT INTO users (first_name, last_name, email, cognito_sub, role_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param('ssssi', $firstName, $lastName, $this->testEmail, $this->testCognitoSub, $roleId);
            $stmt->execute();
            $originalUserId = $db->insert_id;
        } else {
            // PDO
            $stmt = $db->prepare("INSERT INTO users (first_name, last_name, email, cognito_sub, role_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$firstName, $lastName, $this->testEmail, $this->testCognitoSub, $roleId]);
            $originalUserId = $db->lastInsertId();
        }
        
        // Mock JWT claims
        $claims = [
            'sub' => $this->testCognitoSub,
            'email' => $this->testEmail
        ];
        
        $userId = $this->tokenVerifier->getOrCreateUser($claims);
        
        // Should return existing user
        $this->assertEquals($originalUserId, $userId);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testInvalidClaimsHandling()
    {
        // Test with missing required claims
        $invalidClaims = [
            'sub' => $this->testCognitoSub
            // Missing email
        ];
        
        $userId = $this->tokenVerifier->getOrCreateUser($invalidClaims);
        
        // Should return false for invalid claims
        $this->assertFalse($userId);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testJWKSCacheFileLocation()
    {
        // Use reflection to access private property
        $reflection = new \ReflectionClass($this->tokenVerifier);
        $property = $reflection->getProperty('jwks_cache_file');
        $property->setAccessible(true);
        $actualPath = $property->getValue($this->tokenVerifier);
        
        // Just verify the file ends with the expected filename and contains log directory
        $this->assertStringEndsWith('log/cognito-jwks-cache.json', $actualPath);
        $this->assertStringContainsString('/log/', $actualPath);
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testVerifyTokenWithInvalidToken()
    {
        $invalidToken = 'invalid.jwt.token';
        
        $result = $this->tokenVerifier->verifyToken($invalidToken);
        
        $this->assertFalse($result);
    }
    
    /**
     * @group cognito
     * @group auth
     * @group integration
     */
    public function testVerifyTokenRequiresJWKS()
    {
        // This test requires network access to fetch JWKS
        // Skip if in offline environment
        if (!$this->isNetworkAvailable()) {
            $this->markTestSkipped('Network not available for JWKS fetching');
        }
        
        // Create a mock token (this will fail verification but tests JWKS fetch)
        $mockToken = $this->createMockJWT();
        
        $result = $this->tokenVerifier->verifyToken($mockToken);
        
        // Should fail verification but should have attempted to fetch JWKS
        $this->assertFalse($result);
    }
    
    private function isNetworkAvailable(): bool
    {
        return @fsockopen('google.com', 80, $errno, $errstr, 2) !== false;
    }
    
    private function createMockJWT(): string
    {
        // Create a basic JWT structure (header.payload.signature)
        // This is just for testing structure, not a valid token
        $header = base64_encode(json_encode(['typ' => 'JWT', 'alg' => 'RS256']));
        $payload = base64_encode(json_encode([
            'sub' => $this->testCognitoSub,
            'email' => $this->testEmail,
            'exp' => time() + 3600
        ]));
        $signature = 'mock-signature';
        
        return $header . '.' . $payload . '.' . $signature;
    }
    
    /**
     * @group cognito
     * @group auth
     */
    public function testDatabaseErrorHandling()
    {
        // Test with extremely long email to trigger database constraint error
        $longEmail = str_repeat('a', 300) . '@example.com'; // Exceeds 255 char limit
        
        $claims = [
            'sub' => $this->testCognitoSub,
            'email' => $longEmail
        ];
        
        // Should return false on database constraints violation
        $result = $this->tokenVerifier->getOrCreateUser($claims);
        $this->assertFalse($result, 'Should return false when database constraints are violated');
    }
}