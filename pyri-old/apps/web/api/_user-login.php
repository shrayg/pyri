<?php
/**
 * User Login API Endpoint
 * 
 * Handles JWT token login and session creation
 * Called from auth-callback.html after successful OIDC authentication
 */

// Only allow POST requests (check before setting headers)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/shared/logging.inc.php';
require_once __DIR__ . '/shared/test-auth-bypass.inc.php';
require_once __DIR__ . '/shared/session-config.inc.php';

// Read input once and store it
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);

// Check for test authentication bypass FIRST (before any headers are sent)
if (TestAuthBypass::isEnabled()) {
    if ($input && TestAuthBypass::authenticate()) {
        $email = $input['email'] ?? 'puppeteer@test.local';
        flog(LEVEL_INFO, "Test authentication bypass activated for email: {$email}", 'test');
        
        // Use test credentials
        $testCreds = TestAuthBypass::getTestCredentials();
        
        // Generate JWT token for test user
        $jwtToken = JWTAuth::generateToken(
            $testCreds['user_id'],
            $testCreds['email'],
            $testCreds['cognito_sub'],
            'test',
            ['is_test_user' => true]
        );
        
        flog(LEVEL_INFO, "Test user JWT login successful for user_id: {$testCreds['user_id']}", 'test');
        
        // Set response headers for success
        header('Content-Type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        
        // Return success response for test user with JWT
        echo json_encode([
            'success' => true,
            'user_id' => $testCreds['user_id'],
            'email' => $testCreds['email'],
            'is_new_user' => false,
            'redirect_to' => 'home-app-user',
            'token' => $jwtToken,
            'message' => 'Test login successful'
        ]);
        exit;
    }
}

// Set response headers for normal flow
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

require_once __DIR__ . '/shared/cognito-token-verifier.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/db.inc.php';

try {
    flog(LEVEL_DEBUG, 'Login request received', 'auth');
    
    // Input was already parsed above
    if (!$input) {
        flog(LEVEL_WARNING, 'Invalid JSON input received', 'auth');
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON input']);
        exit;
    }
    
    flog(LEVEL_DEBUG, 'Input parsed successfully', 'auth');
    
    // Validate required fields
    if (empty($input['access_token'])) {
        flog(LEVEL_WARNING, 'Missing access_token in request', 'auth');
        http_response_code(400);
        echo json_encode(['error' => 'access_token is required']);
        exit;
    }
    
    if (empty($input['email'])) {
        flog(LEVEL_WARNING, 'Missing email in request', 'auth');
        http_response_code(400);
        echo json_encode(['error' => 'email is required']);
        exit;
    }
    
    flog(LEVEL_DEBUG, 'Required fields validated', 'auth');
    
    $accessToken = $input['access_token'];
    $email = $input['email'];
    $sub = $input['sub'] ?? null; // Optional, can be extracted from token
    
    flog(LEVEL_INFO, "Login attempt for email: {$email}", 'auth');
    
    // Initialize token verifier
    flog(LEVEL_DEBUG, 'Initializing token verifier', 'auth');
    $tokenVerifier = new CognitoTokenVerifier();
    
    // Verify the JWT token
    flog(LEVEL_DEBUG, 'Starting token verification', 'auth');
    $claims = $tokenVerifier->verifyToken($accessToken);
    if (!$claims) {
        flog(LEVEL_WARNING, "Invalid token provided for email: {$email}", 'auth');
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token']);
        exit;
    }
    flog(LEVEL_DEBUG, 'Token verification successful', 'auth');
    
    // Create or get user (we already have the email from frontend)
    $result = $tokenVerifier->getOrCreateUserWithEmailAndStatus($claims, $email);
    if (!$result) {
        flog(LEVEL_ERROR, "Failed to create/get user for email: {$email}", 'auth');
        http_response_code(500);
        echo json_encode(['error' => 'Failed to create user']);
        exit;
    }
    
    $userId = $result['user_id'];
    $isNewUser = $result['is_new_user'];
    $redirectTo = $isNewUser ? 'onboarding' : 'home-app-user';
    
    // Generate JWT token instead of creating session
    $jwtToken = JWTAuth::generateToken(
        $userId,
        $email,
        $claims['sub'],
        'cognito'
    );
    
    flog(LEVEL_INFO, "Successful JWT login for user_id: {$userId}, email: {$email}, new_user: " . ($isNewUser ? 'true' : 'false'), 'auth');
    
    // Return success response with JWT token
    echo json_encode([
        'success' => true,
        'user_id' => $userId,
        'email' => $email,
        'is_new_user' => $isNewUser,
        'redirect_to' => $redirectTo,
        'token' => $jwtToken,
        'message' => 'Login successful'
    ]);
    
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Login API error: ' . $e->getMessage(), 'auth');
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}