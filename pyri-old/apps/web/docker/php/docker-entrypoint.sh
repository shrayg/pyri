#!/bin/bash
set -e

# Apache will start as foreground process at the end

# Wait for MySQL to be ready
echo "Waiting for MySQL to be ready..."
until mysql -h"${DB_HOST:-mysql}" -u"${DB_USER:-root}" -p"${DB_PASSWORD}" -e "SELECT 1" >/dev/null 2>&1; do
    echo "MySQL is not ready yet. Waiting..."
    sleep 2
done
echo "MySQL is ready!"

# Verify critical tools are installed
echo "Verifying system dependencies..."
aspell --version > /dev/null 2>&1 || (echo "ERROR: Aspell not found! Please rebuild the Docker container." && exit 1)
node --version > /dev/null 2>&1 || (echo "ERROR: Node.js not found!" && exit 1)
echo "System dependencies verified successfully"

# Start ChromeDriver in background for Codeception E2E tests
if command -v chromedriver > /dev/null 2>&1; then
    echo "Starting ChromeDriver..."
    chromedriver --port=9515 --whitelisted-ips="" > /var/log/chromedriver.log 2>&1 &
    sleep 2
    if curl -s http://localhost:9515/status > /dev/null 2>&1; then
        echo "ChromeDriver started successfully on port 9515"
    else
        echo "Warning: ChromeDriver may not have started properly"
    fi
else
    echo "ChromeDriver not installed, skipping (rebuild container to install)"
fi

# Working directory already set in Dockerfile

# Install Composer dependencies if vendor directory doesn't exist or phinx is missing
if [ ! -d "vendor" ] || [ ! -f "vendor/bin/phinx" ]; then
    echo "Installing Composer dependencies..."
    if [ "${APP_ENV:-development}" = "production" ]; then
        composer install --no-interaction --prefer-dist --optimize-autoloader --no-dev
    else
        composer install --no-interaction --prefer-dist --optimize-autoloader
    fi
fi

# Install npm dependencies (production only for container builds)
echo "Installing NPM dependencies..."
if [ "${APP_ENV:-development}" = "production" ]; then
    echo "Production environment: installing production dependencies only"
    if ! npm ci --only=production; then
        echo "Warning: NPM production install failed, trying npm install fallback..."
        if ! npm install --production; then
            echo "ERROR: All NPM install attempts failed!"
            echo "Node.js version: $(node --version)"
            echo "NPM version: $(npm --version)"
            ls -la package*.json 2>/dev/null || echo "No package.json found"
        fi
    fi
else
    echo "Development environment: installing all dependencies including devDependencies"
    if ! npm install; then
        echo "ERROR: NPM install failed!"
        echo "Node.js version: $(node --version)"
        echo "NPM version: $(npm --version)"
        ls -la package*.json 2>/dev/null || echo "No package.json found"
        echo "Attempting to clear npm cache and retry..."
        npm cache clean --force
        if ! npm install; then
            echo "ERROR: NPM install failed even after cache clear!"
        fi
    fi
fi

# Generate OpenAPI specification and client files
echo "Generating OpenAPI specification..."
php /var/www/html/api/openapi-spec.php > /var/www/html/api/openapi-spec.yaml 2>/dev/null || echo "Warning: OpenAPI spec generation failed, continuing..."

echo "Generating OpenAPI client files..."
# Generate JavaScript API client from OpenAPI spec
if [ -f "/var/www/html/api/openapi-spec.yaml" ]; then
    echo "Generating JavaScript API client..."
    npx @openapitools/openapi-generator-cli generate \
        -i /var/www/html/api/openapi-spec.yaml \
        -g javascript \
        -o /var/www/html/s3/assets/js/open-api/generated/pyri.api \
        --additional-properties=usePromises=true \
        2>/dev/null || echo "Warning: Client generation failed, continuing..."
    
    # Build the client if package.json exists
    if [ -f "/var/www/html/s3/assets/js/open-api/generated/pyri.api/package.json" ]; then
        echo "Building API client..."
        cd /var/www/html/s3/assets/js/open-api/generated/pyri.api
        npm run build 2>/dev/null || echo "Warning: Client build failed, continuing..."
        cd - > /dev/null  # Return to previous directory
    fi
else
    echo "OpenAPI spec not found, skipping client generation"
fi

# Fix permissions for directories that need write access
echo "Setting directory permissions..."
mkdir -p /var/www/html/log \
         /var/www/html/books/user_uploads \
         /var/www/html/uploads \
         /var/www/html/books/extracted_content \
         /var/www/html/books/covers \
         /var/www/html/books/parsed_content

chown -R www-data:www-data /var/www/html/log /var/www/html/books /var/www/html/uploads
chmod 777 /var/www/html/log
chmod -R 777 /var/www/html/books /var/www/html/uploads
echo "Permissions set successfully"

# Setup and start cron service for background jobs
echo "Setting up cron service..."

# Fix Docker cron hardlink issues (security policy prevents cron from running with many hardlinks)
touch /etc/crontab /etc/cron.*/*

# Ensure environment variables are available to cron jobs
env | grep -v '^_' > /etc/environment

# Setup embedding queue worker cron job (every 2 minutes)
echo "*/2 * * * * /var/www/html/cron/embedding-worker.sh" | crontab -

# Start cron daemon directly in background (more reliable than service command in Docker)
/usr/sbin/cron &

echo "Cron service configured and started"

# Run Phinx migrations (these handle DDL and initial data)
# Set SKIP_PHINX=1 to skip migrations (useful for debugging container startup)
if [ "${SKIP_PHINX:-0}" = "1" ]; then
    echo "SKIP_PHINX=1 set, skipping database migrations and data loading"
elif [ -f "vendor/bin/phinx" ] && [ -f "phinx.php" ]; then
    echo "Running database migrations..."
    vendor/bin/phinx migrate -e ${APP_ENV:-development}

    # Load database data using dedicated script
    echo "Loading database data..."
    if [ "${APP_ENV:-development}" = "development" ]; then
        php scripts/load-database-data.php --test-data
    else
        php scripts/load-database-data.php
    fi
else
    echo "Phinx not found or not configured. Skipping migrations."
fi

# Start Apache as the main foreground process
echo "Starting Apache..."
exec apache2-foreground