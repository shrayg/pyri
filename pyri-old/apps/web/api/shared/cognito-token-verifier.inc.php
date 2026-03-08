<?php
/**
 * AWS Cognito JWT Token Verification Service
 * 
 * Handles verification of JWT tokens issued by AWS Cognito
 * Includes JWKS key fetching and caching
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/environment-constants.php';
require_once __DIR__ . '/../../config/cognito.inc.php';
require_once __DIR__ . '/logging.inc.php';
require_once __DIR__ . '/db.inc.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\JWK;
use Aws\CognitoIdentityProvider\CognitoIdentityProviderClient;
use Aws\Exception\AwsException;

class CognitoTokenVerifier {
    private $jwks_cache_file;
    private $jwks_cache_ttl;
    
    public function __construct() {
        $this->jwks_cache_file = __DIR__ . '/../../log/cognito-jwks-cache.json';
        $this->jwks_cache_ttl = COGNITO_CACHE_JWKS_TTL;
    }
    
    /**
     * Verify JWT token from Cognito
     * 
     * @param string $token JWT token to verify
     * @return array|false Decoded token claims or false on failure
     */
    public function verifyToken($token) {
        try {
            // Get JWKS (with caching)
            $jwks = $this->getJwks();
            if (!$jwks) {
                flog(LEVEL_ERROR, 'Failed to fetch JWKS for token verification', 'auth');
                return false;
            }
            
            // Decode and verify token
            flog(LEVEL_DEBUG, 'Attempting JWT decode with ' . count($jwks) . ' keys', 'auth');
            $decoded = JWT::decode($token, $jwks);
            $claims = (array) $decoded;
            flog(LEVEL_DEBUG, 'JWT decode successful', 'auth');
            
            // Validate token claims
            if (!$this->validateTokenClaims($claims)) {
                flog(LEVEL_WARNING, 'Token validation failed - invalid claims', 'auth');
                return false;
            }
            
            // Store the raw token in claims for later use
            $claims['_raw_token'] = $token;
            
            flog(LEVEL_INFO, 'Token verified successfully for user: ' . $claims['sub'], 'auth');
            return $claims;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Token verification failed: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
    
    /**
     * Get JWKS from Cognito (with caching)
     * 
     * @return array|false JWKS array or false on failure
     */
    private function getJwks() {
        // DISABLED: Cache check - always fetch fresh JWKS for now to avoid key lookup issues
        // TODO: Fix JWK to PEM conversion and re-enable caching
        /*
        if (file_exists($this->jwks_cache_file)) {
            $cache_data = json_decode(file_get_contents($this->jwks_cache_file), true);
            if ($cache_data && time() - $cache_data['timestamp'] < $this->jwks_cache_ttl) {
                flog(LEVEL_DEBUG, 'Using cached JWKS', 'auth');
                return $cache_data['jwks'];
            }
        }
        */
        
        // Fetch fresh JWKS
        try {
            $jwks_response = file_get_contents(COGNITO_JWKS_URI);
            if (!$jwks_response) {
                flog(LEVEL_ERROR, 'Failed to fetch JWKS from Cognito', 'auth');
                return false;
            }
            
            $jwks_data = json_decode($jwks_response, true);
            if (!$jwks_data || !isset($jwks_data['keys'])) {
                flog(LEVEL_ERROR, 'Invalid JWKS response format', 'auth');
                return false;
            }
            
            // Use Firebase JWT's JWK::parseKeySet to properly convert JWK to Key objects
            $jwks = JWK::parseKeySet($jwks_data);
            
            // Cache the JWKS
            $cache_data = [
                'timestamp' => time(),
                'jwks' => $jwks_data
            ];
            file_put_contents($this->jwks_cache_file, json_encode($cache_data));
            
            flog(LEVEL_INFO, 'Fetched and cached fresh JWKS', 'auth');
            
            // Convert for Firebase JWT
            return JWK::parseKeySet($jwks_data);
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Error fetching JWKS: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
    
    /**
     * Validate token claims
     * 
     * @param array $claims Token claims
     * @return bool True if valid, false otherwise
     */
    private function validateTokenClaims($claims) {
        // Check required claims based on token type
        // Access tokens don't have email claim, only ID tokens do
        $token_use = $claims['token_use'] ?? null;
        
        if ($token_use === 'access') {
            // For access tokens, we only need sub, iss, client_id, exp
            $required_claims = ['sub', 'iss', 'client_id', 'exp'];
        } else {
            // For ID tokens, we need email
            $required_claims = ['sub', 'email', 'iss', 'aud', 'exp'];
        }
        
        foreach ($required_claims as $claim) {
            if (!isset($claims[$claim])) {
                flog(LEVEL_WARNING, "Missing required claim: {$claim}", 'auth');
                return false;
            }
        }
        
        // Validate issuer
        if ($claims['iss'] !== COGNITO_ISSUER) {
            flog(LEVEL_WARNING, 'Invalid token issuer: ' . $claims['iss'], 'auth');
            return false;
        }
        
        // Validate audience/client_id based on token type
        if ($token_use === 'access') {
            // Access tokens use client_id
            if ($claims['client_id'] !== COGNITO_CLIENT_ID) {
                flog(LEVEL_WARNING, 'Invalid token client_id: ' . $claims['client_id'], 'auth');
                return false;
            }
        } else {
            // ID tokens use aud
            if (isset($claims['aud']) && $claims['aud'] !== COGNITO_CLIENT_ID) {
                flog(LEVEL_WARNING, 'Invalid token audience: ' . $claims['aud'], 'auth');
                return false;
            }
        }
        
        // Check expiration
        if ($claims['exp'] < time()) {
            flog(LEVEL_INFO, 'Token expired', 'auth');
            return false;
        }
        
        // Validate token use (should be 'access' for access tokens)
        if (isset($claims['token_use']) && $claims['token_use'] !== 'access') {
            flog(LEVEL_WARNING, 'Invalid token use: ' . $claims['token_use'], 'auth');
            return false;
        }
        
        return true;
    }
    
    /**
     * Extract Bearer token from Authorization header
     * 
     * @return string|false Token string or false if not found
     */
    public static function getBearerToken() {
        $headers = getallheaders();
        
        // Check Authorization header
        if (isset($headers['Authorization'])) {
            $auth_header = $headers['Authorization'];
            if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
                return $matches[1];
            }
        }
        
        // Check for authorization in lowercase (some servers)
        if (isset($headers['authorization'])) {
            $auth_header = $headers['authorization'];
            if (preg_match('/Bearer\s+(.*)$/i', $auth_header, $matches)) {
                return $matches[1];
            }
        }
        
        return false;
    }
    
    /**
     * Fetch user attributes from Cognito using access token
     * 
     * @param string $accessToken The access token
     * @return array|false User attributes or false on failure
     */
    private function fetchUserFromCognito($accessToken) {
        try {
            // Initialize Cognito client
            $client = new CognitoIdentityProviderClient([
                'version' => 'latest',
                'region'  => 'eu-north-1', // Extract from COGNITO_ISSUER
                'credentials' => false // We're using public API with user's access token
            ]);
            
            // Call GetUser API with the access token
            $result = $client->getUser([
                'AccessToken' => $accessToken
            ]);
            
            // Extract attributes into associative array
            $attributes = [];
            foreach ($result['UserAttributes'] as $attr) {
                $attributes[$attr['Name']] = $attr['Value'];
            }
            
            flog(LEVEL_INFO, 'Fetched user attributes from Cognito for sub: ' . ($attributes['sub'] ?? 'unknown'), 'auth');
            return $attributes;
            
        } catch (AwsException $e) {
            flog(LEVEL_ERROR, 'AWS SDK error fetching user from Cognito: ' . $e->getAwsErrorMessage(), 'auth');
            return false;
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Error fetching user from Cognito: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
    
    /**
     * Get or create user based on Cognito claims
     * 
     * @param array $claims Decoded JWT claims
     * @param string $accessToken Optional access token for fetching user details
     * @return int|false User ID or false on failure
     */
    public function getOrCreateUser($claims, $accessToken = null) {
        try {
            // Validate required claims
            if (empty($claims['sub'])) {
                flog(LEVEL_WARNING, 'Missing required claim: sub', 'auth');
                return false;
            }
            
            // Get email from claims or fetch from Cognito
            $email = null;
            if (!empty($claims['email'])) {
                $email = $claims['email'];
            } elseif ($accessToken) {
                // Fetch user attributes from Cognito
                $attributes = $this->fetchUserFromCognito($accessToken);
                if ($attributes && isset($attributes['email'])) {
                    $email = $attributes['email'];
                }
            }
            
            if (empty($email)) {
                flog(LEVEL_WARNING, 'Could not determine user email', 'auth');
                return false;
            }
            
            $db = getDbConnection();
            
            // Check if user exists by cognito_sub
            $stmt = $db->prepare("SELECT id FROM users WHERE cognito_sub = ?");
            $stmt->execute([$claims['sub']]);
            $user = $stmt->fetch();
            
            if ($user) {
                flog(LEVEL_DEBUG, 'Found existing user for Cognito sub: ' . $claims['sub'], 'auth');
                return (int) $user['id'];
            }
            
            // Check if user exists by email (for migration)
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND cognito_sub IS NULL");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Migrate existing user to Cognito
                $user_id = (int) $user['id'];
                
                $stmt = $db->prepare("UPDATE users SET cognito_sub = ? WHERE id = ?");
                $stmt->execute([$claims['sub'], $user_id]);
                
                flog(LEVEL_INFO, 'Migrated existing user to Cognito: ' . $email, 'auth');
                return $user_id;
            }
            
            // Create new user — use Cognito claims for name if available
            $first_name = $claims['given_name'] ?? '';
            $last_name = $claims['family_name'] ?? '';
            $default_role_id = 1; // Default user role
            
            $stmt = $db->prepare("INSERT INTO users (email, first_name, last_name, cognito_sub, role_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$email, $first_name, $last_name, $claims['sub'], $default_role_id]);
            
            $user_id = $db->lastInsertId();
            flog(LEVEL_INFO, 'Created new user from Cognito: ' . $email, 'auth');
            
            return (int) $user_id;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Error in getOrCreateUser: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
    
    /**
     * Get or create user with email provided from frontend
     * 
     * @param array $claims Decoded JWT claims
     * @param string $email Email from frontend OIDC profile
     * @return int|false User ID or false on failure
     */
    public function getOrCreateUserWithEmail($claims, $email) {
        try {
            // Validate required claims
            if (empty($claims['sub'])) {
                flog(LEVEL_WARNING, 'Missing required claim: sub', 'auth');
                return false;
            }
            
            if (empty($email)) {
                flog(LEVEL_WARNING, 'Email is required', 'auth');
                return false;
            }
            
            $db = getDbConnection();
            
            // Check if user exists by cognito_sub
            $stmt = $db->prepare("SELECT id FROM users WHERE cognito_sub = ?");
            $stmt->execute([$claims['sub']]);
            $user = $stmt->fetch();
            
            if ($user) {
                flog(LEVEL_DEBUG, 'Found existing user for Cognito sub: ' . $claims['sub'], 'auth');
                return (int) $user['id'];
            }
            
            // Check if user exists by email (for migration)
            $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND cognito_sub IS NULL");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                // Migrate existing user to Cognito
                $user_id = (int) $user['id'];
                
                $stmt = $db->prepare("UPDATE users SET cognito_sub = ? WHERE id = ?");
                $stmt->execute([$claims['sub'], $user_id]);
                
                flog(LEVEL_INFO, 'Migrated existing user to Cognito: ' . $email, 'auth');
                return $user_id;
            }
            
            // Create new user with email from frontend
            $first_name = '';
            $last_name = '';
            $default_role_id = 1; // Default user role
            
            $stmt = $db->prepare("INSERT INTO users (email, first_name, last_name, cognito_sub, role_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$email, $first_name, $last_name, $claims['sub'], $default_role_id]);
            
            $user_id = $db->lastInsertId();
            flog(LEVEL_INFO, 'Created new user from Cognito: ' . $email, 'auth');
            
            return (int) $user_id;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Error in getOrCreateUserWithEmail: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
    
    /**
     * Get or create user with email and return status information
     * 
     * @param array $claims Decoded JWT claims
     * @param string $email Email from frontend OIDC profile
     * @return array|false Array with user_id and is_new_user status, or false on failure
     */
    public function getOrCreateUserWithEmailAndStatus($claims, $email) {
        try {
            // Validate required claims
            if (empty($claims['sub'])) {
                flog(LEVEL_WARNING, 'Missing required claim: sub', 'auth');
                return false;
            }
            
            if (empty($email)) {
                flog(LEVEL_WARNING, 'Email is required', 'auth');
                return false;
            }
            
            $db = getDbConnection();
            $isNewUser = false;
            
            // Check if user exists by cognito_sub
            $stmt = $db->prepare("SELECT id FROM users WHERE cognito_sub = ?");
            $stmt->execute([$claims['sub']]);
            $user = $stmt->fetch();
            
            if ($user) {
                flog(LEVEL_DEBUG, 'Found existing user for Cognito sub: ' . $claims['sub'], 'auth');
                return [
                    'user_id' => (int) $user['id'],
                    'is_new_user' => false
                ];
            }
            
            // Check if user exists by email (for migration or different auth method)
            $stmt = $db->prepare("SELECT id, cognito_sub FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user) {
                $user_id = (int) $user['id'];
                
                if ($user['cognito_sub'] === null) {
                    // Migrate existing user to Cognito (first time Cognito login)
                    $stmt = $db->prepare("UPDATE users SET cognito_sub = ? WHERE id = ?");
                    $stmt->execute([$claims['sub'], $user_id]);
                    
                    flog(LEVEL_INFO, 'Migrated existing user to Cognito: ' . $email, 'auth');
                } else if ($user['cognito_sub'] !== $claims['sub']) {
                    // User exists with different cognito_sub (different auth method: email/password vs Google)
                    // Update to the new cognito_sub (latest authentication method)
                    $stmt = $db->prepare("UPDATE users SET cognito_sub = ? WHERE id = ?");
                    $stmt->execute([$claims['sub'], $user_id]);
                    
                    flog(LEVEL_INFO, 'Updated cognito_sub for existing user (different auth method): ' . $email . ' from ' . $user['cognito_sub'] . ' to ' . $claims['sub'], 'auth');
                }
                
                return [
                    'user_id' => $user_id,
                    'is_new_user' => false // Existing user
                ];
            }
            
            // Create new user with email from frontend
            $first_name = '';
            $last_name = '';
            $default_role_id = 1; // Default user role
            
            $stmt = $db->prepare("INSERT INTO users (email, first_name, last_name, cognito_sub, role_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$email, $first_name, $last_name, $claims['sub'], $default_role_id]);
            
            $user_id = $db->lastInsertId();
            flog(LEVEL_INFO, 'Created new user from Cognito: ' . $email, 'auth');
            
            return [
                'user_id' => (int) $user_id,
                'is_new_user' => true // Brand new user
            ];
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Error in getOrCreateUserWithEmailAndStatus: ' . $e->getMessage(), 'auth');
            return false;
        }
    }
}