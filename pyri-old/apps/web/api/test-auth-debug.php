<?php
require_once __DIR__ . '/../config/environment-constants.php';
require_once __DIR__ . '/shared/test-auth-bypass.inc.php';

header('Content-Type: application/json');

$debug = [
    'environment' => [
        'APP_ENV' => defined('APP_ENV') ? APP_ENV : 'undefined',
        'IS_PRODUCTION' => defined('IS_PRODUCTION') ? IS_PRODUCTION : 'undefined',
        'TEST_USER_ENABLED' => defined('TEST_USER_ENABLED') ? TEST_USER_ENABLED : 'undefined'
    ],
    'request_headers' => [
        'User-Agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'undefined',
        'Authorization' => getallheaders()['Authorization'] ?? 'undefined'
    ],
    'test_auth_bypass' => [
        'is_enabled' => TestAuthBypass::isEnabled(),
        'can_authenticate' => TestAuthBypass::authenticate()
    ]
];

echo json_encode($debug, JSON_PRETTY_PRINT);