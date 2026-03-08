<?php
/**
 * Socket.IO Configuration API Endpoint (DEPRECATED)
 *
 * Socket.IO has been removed from Pyri.
 * This endpoint returns a disabled status for backward compatibility.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit();
}

echo json_encode([
    'enabled' => false,
    'message' => 'Socket.IO has been deprecated and removed from Pyri'
]);
