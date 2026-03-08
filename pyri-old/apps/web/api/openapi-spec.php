<?php
error_reporting(E_ERROR | E_PARSE); // Suppress warnings
require(__DIR__ . "/../vendor/autoload.php");

use OpenApi\Analysers\TokenAnalyser;
use OpenApi\Generator;

// Create a generator with TokenAnalyser instead of ReflectionAnalyser
// TokenAnalyser doesn't require classes to exist, just parses PHP tokens
$generator = new Generator();
$generator->setAnalyser(new TokenAnalyser());

// Scan the /openapi folder for annotations
$openapi = $generator->generate([__DIR__ . '/../openapi']);

// Save to file
$yamlContent = $openapi->toYaml();
file_put_contents(__DIR__ . '/openapi-spec.yaml', $yamlContent);

// Also output for direct access
header('Content-Type: application/x-yaml');
echo $yamlContent;