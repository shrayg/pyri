<?php
/**
 * OpenAPI annotation processor and spec generator using swagger-php
 */

require_once __DIR__ . '/../../config/config.inc.php';
require_once __DIR__ . '/openapi-config.inc.php';
require_once __DIR__ . '/openapi-schemas.inc.php';

use OpenApi\Generator;
use OpenApi\Util;

class OpenAPIProcessor {
    private string $apiDir;

    public function __construct() {
        $this->apiDir = realpath(__DIR__ . '/..');
    }

    /**
     * Generate OpenAPI spec using swagger-php
     */
    public function generateSpecArray(): array {
        try {
            // Suppress warnings from swagger-php
            $oldErrorReporting = error_reporting(E_ERROR | E_PARSE);
            
            // Use swagger-php to scan and generate the spec, excluding shared directory
            $openapi = Generator::scan([$this->apiDir], [
                'exclude' => [$this->apiDir . '/shared']
            ]);
            
            // Restore error reporting
            error_reporting($oldErrorReporting);
            
            // Convert to array
            $spec = json_decode($openapi->toJson(), true);
            
            // Ensure we have basic structure even if swagger-php didn't find everything
            if (!isset($spec['info'])) {
                $spec['info'] = [
                    'title' => 'Pyri Web System API',
                    'description' => 'API for the Pyri reading and writing platform',
                    'version' => '1.0.0'
                ];
            }
            
            if (!isset($spec['servers'])) {
                $spec['servers'] = [
                    [
                        'url' => rtrim(API_BASE_URL, '/'),
                        'description' => $this->getServerDescription()
                    ]
                ];
            }
            
            if (!isset($spec['paths'])) {
                $spec['paths'] = [];
            }
            
            return $spec;
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, 'Swagger-PHP generation failed: ' . $e->getMessage(), 'OPENAPI');
            throw $e;
        }
    }
    
    private function getServerDescription(): string {
        if (defined('IS_PRODUCTION') && IS_PRODUCTION) {
            return 'Production API Server (https://pyri.app)';
        } elseif (defined('IS_DEVELOPMENT') && IS_DEVELOPMENT) {
            // Handle both localhost and localhost:8080 access in development
            $http_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            if (strpos($http_host, ':8080') !== false) {
                return 'Development API Server (localhost:8080)';
            } else {
                return 'Development API Server (localhost)';
            }
        } else {
            return 'API Server';
        }
    }
    
}