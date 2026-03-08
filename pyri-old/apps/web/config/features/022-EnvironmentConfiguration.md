# Feature 022: Environment Configuration and Development Constants

## Overview
Implement a comprehensive environment configuration system using .env files and global constants to separate development and production settings, preventing accidental deployment of development-only parameters.

## Problem Statement
Currently, development-specific parameters (like throttling multipliers, debug flags, etc.) are hardcoded in source files, leading to:
- Risk of accidentally deploying dev settings to production
- Manual search-and-replace operations before deployment
- Inconsistent development vs production behavior
- Difficulty tracking all development-only modifications

## Proposed Solution

### 1. Environment Configuration System
- Add `.env` file support for environment-specific configuration
- Create separate `.env.development` and `.env.production` files
- Implement PHP environment variable loading
- Add JavaScript environment detection

### 2. Global Constants Structure
Create centralized constants for:
- **Reading Analytics**: Throttling multipliers, debug logging levels
- **API Settings**: Rate limits, timeout values, debug modes
- **UI Behavior**: Debug panels, console logging, test data visibility
- **Security**: CORS settings, authentication bypass flags (dev only)

### 3. Implementation Files

#### Backend (PHP)
```php
// config/environment.php
<?php
class Environment {
    private static $config = null;
    
    public static function load() {
        // Load .env file based on environment
        $envFile = self::isDevelopment() ? '.env.development' : '.env.production';
        // Parse and set environment variables
    }
    
    public static function get($key, $default = null) {
        // Get environment-specific value
    }
    
    public static function isDevelopment() {
        return $_ENV['APP_ENV'] === 'development';
    }
}
```

#### Frontend (JavaScript)
```javascript
// assets/js/environment.js
class Environment {
    static config = null;
    
    static async load() {
        // Load environment config from backend API
        const response = await fetch('/api/environment-config');
        this.config = await response.json();
    }
    
    static get(key, defaultValue = null) {
        return this.config?.[key] ?? defaultValue;
    }
    
    static isDevelopment() {
        return this.get('APP_ENV') === 'development';
    }
}
```

### 4. Configuration Examples

#### .env.development
```
APP_ENV=development
DEBUG_MODE=true
READING_THROTTLE_MULTIPLIER=10
API_RATE_LIMIT_MULTIPLIER=5
CONSOLE_LOGGING_ENABLED=true
CORS_ALLOW_ALL=true
```

#### .env.production
```
APP_ENV=production
DEBUG_MODE=false
READING_THROTTLE_MULTIPLIER=1
API_RATE_LIMIT_MULTIPLIER=1
CONSOLE_LOGGING_ENABLED=false
CORS_ALLOW_ALL=false
```

### 5. Usage in Code

#### Replace hardcoded values:
```javascript
// BEFORE (hardcoded dev multiplier)
const maxWordsIncrease = Math.floor(userReadingSpeed * timeSinceLastUpdate * 10);

// AFTER (environment-based)
const throttleMultiplier = Environment.get('READING_THROTTLE_MULTIPLIER', 1);
const maxWordsIncrease = Math.floor(userReadingSpeed * timeSinceLastUpdate * throttleMultiplier);
```

#### Conditional development features:
```javascript
// Debug logging only in development
if (Environment.isDevelopment()) {
    console.log('Reading speed throttled:', data);
}
```

## Technical Requirements

### File Structure
```
config/
├── .env.development
├── .env.production
├── environment.php
└── environment-constants.php

s3/assets/js/
├── environment.js
└── environment-loader.js

api/
└── environment-config.php
```

### Security Considerations
- `.env` files must be added to `.gitignore`
- Provide `.env.example` with safe default values
- Validate environment variables on application startup
- Log environment loading errors appropriately

### Deployment Process
1. Environment detection based on server configuration
2. Automatic `.env` file selection
3. Validation of required environment variables
4. Graceful fallback to safe defaults

## Benefits
- **Zero Risk Deployments**: No more hardcoded dev parameters
- **Consistent Environments**: Clear separation between dev/prod
- **Easy Configuration**: Single source of truth for environment settings
- **Maintainable Code**: Clean separation of configuration from logic
- **Team Collaboration**: Standardized development settings

## Migration Plan
1. Create environment configuration system
2. Identify all hardcoded dev parameters in codebase
3. Replace hardcoded values with environment-based constants
4. Update deployment documentation
5. Test both development and production configurations

## Testing
- Verify correct environment detection
- Test all features in both development and production modes
- Validate fallback behavior for missing configuration
- Ensure security settings are properly applied

## Related Features
- Feature 017: Reading Interface (throttling parameters)
- Feature 020: Reading Progress (analytics settings)
- All features requiring debug/production mode differences

## Status
- Status: Proposed
- Priority: High
- Estimated Effort: 2-3 days
- Dependencies: None