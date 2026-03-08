<?php
require_once '../config/config.inc.php';
require_once 'shared/db.inc.php';
require_once 'shared/ip-rate-limiter.inc.php';
require_once 'shared/email-validator.inc.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS request for CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

flog(LEVEL_DEBUG, 'Early access API called - Method: ' . $_SERVER['REQUEST_METHOD'] . ' IP: ' . IP, 'API');

try {
    // Step 1: Check IP rate limiting FIRST (before any processing)
    $ipRateLimiter = new IpRateLimiter();
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '0.0.0.0';
    
    // Allow 5 requests per hour per IP for early access signup
    $ipRateLimiter->checkLimit($ipAddress, 'early_access', 5, 3600, true);
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Only POST method allowed');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['email'])) {
        throw new Exception('Email is required');
    }

    $email = EmailValidator::sanitize($input['email']);
    
    // Step 2: Comprehensive email validation
    $validationResult = EmailValidator::validate($email, [
        'check_mx' => true,
        'check_disposable' => true,
        'suggest_corrections' => true
    ]);
    
    if (!$validationResult['valid']) {
        // Log suspicious activity
        if (isset($validationResult['is_disposable']) && $validationResult['is_disposable']) {
            flog(LEVEL_WARNING, "Disposable email attempt from IP $ipAddress: $email", 'security');
        }
        
        // Return user-friendly error
        $errorMessage = 'Please provide a valid email address';
        if (!empty($validationResult['errors'])) {
            $errorMessage = $validationResult['errors'][0];
        }
        
        // Include suggestions if available
        $response = [
            'success' => false,
            'message' => $errorMessage
        ];
        
        if (!empty($validationResult['suggestions'])) {
            $response['suggestion'] = $validationResult['suggestions'][0]['message'];
        }
        
        http_response_code(400);
        echo json_encode($response);
        exit;
    }

    // Step 3: Basic bot detection
    $browser_id = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
    
    // Check for common bot patterns in user agent
    $botPatterns = [
        'bot', 'crawler', 'spider', 'scraper', 'curl', 'wget', 
        'python', 'java/', 'perl', 'ruby', 'go-http', 'postman'
    ];
    
    $userAgentLower = strtolower($browser_id);
    foreach ($botPatterns as $pattern) {
        if (strpos($userAgentLower, $pattern) !== false) {
            flog(LEVEL_WARNING, "Bot detected from IP $ipAddress with UA: $browser_id", 'security');
            
            // Don't reveal we detected a bot, just fail silently
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Request blocked'
            ]);
            exit;
        }
    }
    
    // Check for headless browser indicators (if frontend sends additional data)
    if (isset($input['_hp']) && !empty($input['_hp'])) {
        // Honeypot field was filled (bots often fill all fields)
        flog(LEVEL_WARNING, "Honeypot triggered from IP $ipAddress", 'security');
        
        // Pretend success to fool bots
        echo json_encode([
            'success' => true,
            'message' => 'Thank you, you will be notified first once we go live.'
        ]);
        exit;
    }
    
    // Check if email already exists
    $existing = sqlSelect1(
        "SELECT id FROM early_access WHERE email_address = ?",
        "s",
        [$email]
    );
    
    if ($existing) {
        echo json_encode([
            'success' => true,
            'message' => 'Thank you, you will be notified first once we go live.'
        ]);
        exit;
    }

    // Insert new email
    $result = sqlQuery(
        "INSERT INTO early_access (email_address, ip_address, browser_identification) VALUES (?, ?, ?)",
        "sss",
        [$email, IP, $browser_id]
    );

    if ($result) {
        flog(LEVEL_INFO, "Early access signup successful - Email: $email, IP: $ipAddress", 'API');
        
        // Log successful signup in security audit log
        if (function_exists('sqlQuery')) {
            sqlQuery(
                "INSERT INTO security_audit_logs (user_id, event_type, event_details, ip_address, user_agent) 
                 VALUES (NULL, 'early_access_signup', ?, ?, ?)",
                "sss",
                [json_encode(['email' => $email]), $ipAddress, $browser_id]
            );
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Thank you, you will be notified first once we go live.'
        ]);
    } else {
        throw new Exception('Failed to save email');
    }

} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Early access API error: ' . $e->getMessage(), 'API');
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}
?>