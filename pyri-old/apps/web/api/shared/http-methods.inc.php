<?php
/**
 * HTTP Method Validation Utilities
 * Provides reusable functions for enforcing RESTful HTTP method restrictions
 */

/**
 * Validate that the current request uses one of the allowed HTTP methods
 * 
 * @param array $allowedMethods Array of allowed HTTP methods (e.g., ['GET', 'POST'])
 * @param bool $exitOnFail Whether to exit with error response or return false
 * @return bool Returns true if method is allowed, false if not allowed and exitOnFail is false
 * 
 * Usage examples:
 * - validateHttpMethod(['GET']) - Only allow GET
 * - validateHttpMethod(['GET', 'POST']) - Allow GET and POST
 * - validateHttpMethod(['PUT'], false) - Check PUT, don't exit on fail
 */
function validateHttpMethod($allowedMethods, $exitOnFail = true) {
    $currentMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    
    // Always allow OPTIONS for CORS
    if ($currentMethod === 'OPTIONS') {
        return true;
    }
    
    // Check if current method is in allowed methods
    if (in_array($currentMethod, $allowedMethods)) {
        return true;
    }
    
    // Method not allowed
    if ($exitOnFail) {
        http_response_code(405); // Method Not Allowed
        
        // Set Allow header with allowed methods plus OPTIONS
        $allowHeader = implode(', ', array_merge($allowedMethods, ['OPTIONS']));
        header("Allow: $allowHeader");
        
        // Return error response
        echo json_encode([
            'success' => false,
            'error' => "Method not allowed. Allowed methods: " . implode(', ', $allowedMethods),
            'allowed_methods' => $allowedMethods
        ]);
        exit();
    }
    
    return false;
}

/**
 * Convenience function for GET-only endpoints
 */
function requireGetMethod() {
    return validateHttpMethod(['GET']);
}

/**
 * Convenience function for POST-only endpoints (for creating resources)
 */
function requirePostMethod() {
    return validateHttpMethod(['POST']);
}

/**
 * Convenience function for PUT-only endpoints (for updating resources)
 */
function requirePutMethod() {
    return validateHttpMethod(['PUT']);
}

/**
 * Convenience function for DELETE-only endpoints
 */
function requireDeleteMethod() {
    return validateHttpMethod(['DELETE']);
}

/**
 * Convenience function for GET and POST endpoints (read and create)
 */
function allowGetAndPost() {
    return validateHttpMethod(['GET', 'POST']);
}

/**
 * Convenience function for full CRUD endpoints
 */
function allowCrudMethods() {
    return validateHttpMethod(['GET', 'POST', 'PUT', 'DELETE']);
}

/**
 * Get the current HTTP method
 */
function getCurrentHttpMethod() {
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

/**
 * Check if current request is a specific method
 */
function isGetRequest() {
    return getCurrentHttpMethod() === 'GET';
}

function isPostRequest() {
    return getCurrentHttpMethod() === 'POST';
}

function isPutRequest() {
    return getCurrentHttpMethod() === 'PUT';
}

function isDeleteRequest() {
    return getCurrentHttpMethod() === 'DELETE';
}

function isOptionsRequest() {
    return getCurrentHttpMethod() === 'OPTIONS';
}