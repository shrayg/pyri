<?php
/**
 * Environment Configuration Loader
 * Handles loading and accessing environment variables from .env files
 */

class Environment {
    private static $config = null;
    private static $loaded = false;
    
    /**
     * Load environment configuration from .env file
     */
    public static function load() {
        if (self::$loaded) {
            return;
        }
        
        // Determine environment
        $environment = self::detectEnvironment();
        
        // Load appropriate .env file
        $envFile = dirname(__DIR__) . '/.env.' . $environment;
        
        // Fallback to .env if specific environment file doesn't exist
        if (!file_exists($envFile)) {
            $envFile = dirname(__DIR__) . '/.env';
        }
        
        if (file_exists($envFile)) {
            self::$config = self::parseEnvFile($envFile);

            // Set environment variables from .env file only if not already set
            // by Docker/system environment (Docker env vars take precedence)
            foreach (self::$config as $key => $value) {
                $existing = getenv($key);
                if ($existing === false) {
                    putenv("$key=$value");
                    $_ENV[$key] = $value;
                } else {
                    // Docker/system env var takes precedence; update config to reflect actual value
                    self::$config[$key] = $existing;
                    $_ENV[$key] = $existing;
                }
            }
        }
        
        self::$loaded = true;
    }
    
    /**
     * Parse .env file and return key-value pairs
     */
    private static function parseEnvFile($file) {
        $config = [];
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            // Skip comments
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            
            // Parse key=value
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                
                // Remove quotes if present
                if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                    (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                    $value = substr($value, 1, -1);
                }
                
                $config[$key] = $value;
            }
        }
        
        // Resolve variable substitutions
        $config = self::resolveVariables($config);
        
        return $config;
    }
    
    /**
     * Resolve variable substitutions in config values
     */
    private static function resolveVariables($config) {
        $resolved = $config;
        $maxIterations = 10; // Prevent infinite loops
        
        for ($i = 0; $i < $maxIterations; $i++) {
            $hasSubstitutions = false;
            
            foreach ($resolved as $key => $value) {
                if (is_string($value) && preg_match_all('/\$\{([^}]+)\}/', $value, $matches)) {
                    $hasSubstitutions = true;
                    
                    foreach ($matches[1] as $index => $varName) {
                        $placeholder = $matches[0][$index];
                        $replacement = isset($resolved[$varName]) ? $resolved[$varName] : '';
                        $resolved[$key] = str_replace($placeholder, $replacement, $resolved[$key]);
                    }
                }
            }
            
            if (!$hasSubstitutions) {
                break;
            }
        }
        
        return $resolved;
    }
    
    /**
     * Detect current environment
     */
    private static function detectEnvironment() {
        // Check for production domain
        if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 'pyri.app') !== false) {
            return 'production';
        }
        
        // Check for testing environment
        if (isset($_ENV['APP_ENV']) && $_ENV['APP_ENV'] === 'testing') {
            return 'testing';
        }
        
        // Check environment variables
        if (isset($_ENV['APP_ENV'])) {
            return $_ENV['APP_ENV'];
        }
        
        if (isset($_SERVER['APP_ENV'])) {
            return $_SERVER['APP_ENV'];
        }
        
        // Default: development (works for both localhost and localhost:8080)
        return 'development';
    }
    
    /**
     * Get environment variable value
     */
    public static function get($key, $default = null) {
        if (!self::$loaded) {
            self::load();
        }
        
        if (isset($_ENV[$key])) {
            $value = $_ENV[$key];
            
            // Convert string booleans to actual booleans
            if ($value === 'true') return true;
            if ($value === 'false') return false;
            
            // Return numeric values as appropriate type
            if (is_numeric($value)) {
                return strpos($value, '.') !== false ? (float)$value : (int)$value;
            }
            
            return $value;
        }
        
        return $default;
    }
    
    /**
     * Check if environment is development
     */
    public static function isDevelopment() {
        return self::get('APP_ENV', 'development') === 'development';
    }
    
    /**
     * Check if environment is local (host access)
     */
    public static function isLocal() {
        return self::get('APP_ENV', 'development') === 'local';
    }
    
    /**
     * Check if environment is production
     */
    public static function isProduction() {
        return self::get('APP_ENV', 'development') === 'production';
    }
    
    /**
     * Check if debug mode is enabled
     */
    public static function isDebug() {
        return self::get('APP_DEBUG', false) === true;
    }
    
    /**
     * Get all configuration values
     */
    public static function all() {
        if (!self::$loaded) {
            self::load();
        }
        
        return self::$config;
    }
    
    /**
     * Get safe configuration for frontend
     * Excludes sensitive values like passwords
     */
    public static function getSafeConfig() {
        $config = self::all();
        $safeConfig = [];
        
        // Define keys that are safe to expose to frontend
        $safeKeys = [
            'APP_ENV',
            'APP_DEBUG',
            'API_BASE_URL',
            'API_TIMEOUT',
            'READING_THROTTLE_MULTIPLIER',
            'READING_ANALYTICS_DEBUG',
            'READING_PROGRESS_INTERVAL',
            'CONSOLE_LOGGING_ENABLED',
            'DEBUG_PANELS_ENABLED',
            'SHOW_TEST_DATA',
            'FEATURE_READING_ANALYTICS',
            'FEATURE_AI_NOTES',
            'FEATURE_READING_GOALS',
            'FEATURE_SPACED_REPETITION',
            'SOCKETIO_ENABLED'
        ];
        
        foreach ($safeKeys as $key) {
            if (isset($config[$key])) {
                $safeConfig[$key] = self::get($key);
            }
        }
        
        return $safeConfig;
    }
}

// Auto-load environment on include
Environment::load();