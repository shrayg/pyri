<?php
/**
 * OpenAPI configuration and initialization
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../config/config.inc.php';

use cebe\openapi\spec\OpenApi;
use cebe\openapi\spec\Info;
use cebe\openapi\spec\Server;

class OpenAPIConfig {
    public static function getBaseSpec(): OpenApi {
        $openapi = new OpenApi([
            'openapi' => '3.0.3',
            'info' => new Info([
                'title' => 'Pyri Web System API',
                'description' => 'API for the Pyri reading and writing platform',
                'version' => '1.0.0',
            ]),
            'servers' => [
                new Server([
                    'url' => WEB_SERVER . 'api',
                    'description' => 'Main API Server'
                ])
            ],
        ]);

        return $openapi;
    }
}