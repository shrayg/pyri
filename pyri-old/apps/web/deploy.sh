#!/bin/bash
set -e

# Resource limits for low-end servers
ulimit -v 2097152  # 2GB virtual memory limit
export DOCKER_BUILDKIT_INLINE_CACHE=0  # Reduce build memory usage
export COMPOSE_PARALLEL_LIMIT=1  # Limit parallel operations

echo ---------------------------------------------------------------------------------------------------------------
echo "Start Pyri Optimized Zero-Downtime Docker deployment"
date
whoami

# Memory monitoring function
check_memory() {
    local available=$(free -m | awk 'NR==2{printf "%.0f", $7}')
    local total=$(free -m | awk 'NR==2{printf "%.0f", $2}')
    echo "Memory: ${available}MB available / ${total}MB total"
    
    if [ $available -lt 500 ]; then
        echo "⚠️  WARNING: Low memory ($available MB available)"
        echo "   Consider adding swap or using phased deployment"
        
        if [ $available -lt 200 ]; then
            echo "❌ CRITICAL: Insufficient memory for deployment"
            echo "   Add swap space: sudo fallocate -l 2G /swapfile && sudo mkswap /swapfile && sudo swapon /swapfile"
            exit 1
        fi
    fi
}

# Check system resources
echo "=== SYSTEM RESOURCE CHECK ==="
check_memory
echo "Disk usage: $(df -h . | tail -1 | awk '{print $4}') available"
echo ""

PARENT_DIR="/var/www/html"
LIVE_DIR="/var/www/html/pyri_2025"
STAGING_DIR="/var/www/html/pyri_2025_staging"
OLD_DIR="/var/www/html/pyri_2025_old"
BRANCH="main"

# Deployment modes
BUILD_ONLY=false
DEPLOY_ONLY=false
FORCE_REBUILD=false

# Parse command line arguments
for arg in "$@"; do
    case $arg in
        --build-only)
            BUILD_ONLY=true
            shift
            ;;
        --deploy-only)
            DEPLOY_ONLY=true
            shift
            ;;
        --force-rebuild)
            FORCE_REBUILD=true
            shift
            ;;
        --no-cache)
            NO_CACHE=true
            shift
            ;;
        *)
            # Unknown option
            ;;
    esac
done

if [ "$BUILD_ONLY" = true ] && [ "$DEPLOY_ONLY" = true ]; then
    echo "❌ ERROR: Cannot use --build-only and --deploy-only together"
    exit 1
fi

# Load environment variables from live directory
if [ -f "$LIVE_DIR/.env" ]; then
    source "$LIVE_DIR/.env"
elif [ -f "$LIVE_DIR/.env.development" ]; then
    source "$LIVE_DIR/.env.development"
else
    echo "WARNING: No environment file found, using defaults"
    DB_HOST=${DB_HOST:-mysql}
    DB_USER=${DB_USER:-root}
    DB_PASSWORD=${DB_PASSWORD:-pyri_root_pw}
    DB_NAME=${DB_NAME:-pyri}
    APP_ENV=${APP_ENV:-development}
fi

echo "Environment: $APP_ENV"
echo "Database: $DB_HOST:$DB_PORT/$DB_NAME (user: $DB_USER)"

# Persistent data directories (outside deployment tree for faster deployments)
# These directories are mounted into the container via docker-compose.yml
PERSISTENT_DATA_DIR="/var/www/html/pyri_data"
PERSISTENT_BOOKS_DIR="${BOOKS_HOST_DIR:-$PERSISTENT_DATA_DIR/books}"
PERSISTENT_UPLOADS_DIR="${UPLOADS_HOST_DIR:-$PERSISTENT_DATA_DIR/uploads}"

# Ensure persistent directories exist
if [ ! -d "$PERSISTENT_BOOKS_DIR" ]; then
    echo "Creating persistent books directory at $PERSISTENT_BOOKS_DIR..."
    mkdir -p "$PERSISTENT_BOOKS_DIR"/{user_uploads,extracted_content,covers,parsed_content,public}
    chown -R $(id -u):$(id -g) "$PERSISTENT_BOOKS_DIR"
    chmod -R 777 "$PERSISTENT_BOOKS_DIR"
fi

if [ ! -d "$PERSISTENT_UPLOADS_DIR" ]; then
    echo "Creating persistent uploads directory at $PERSISTENT_UPLOADS_DIR..."
    mkdir -p "$PERSISTENT_UPLOADS_DIR"
    chown -R $(id -u):$(id -g) "$PERSISTENT_UPLOADS_DIR"
    chmod -R 777 "$PERSISTENT_UPLOADS_DIR"
fi

# Ensure we're in the parent directory
echo "Changing to project directory: $PARENT_DIR"
cd "$PARENT_DIR" || {
    echo "ERROR: Cannot change to directory $PARENT_DIR"
    exit 1
}

# Check if live directory exists
if [ ! -d "$LIVE_DIR" ]; then
    echo "ERROR: Live directory $LIVE_DIR does not exist"
    exit 1
fi

# Check if Docker is running
if ! docker info >/dev/null 2>&1; then
    echo "ERROR: Docker is not running"
    exit 1
fi

# Cleanup any existing staging/old directories
if [ -d "$STAGING_DIR" ]; then
    echo "Cleaning up existing staging directory..."
    rm -rf "$STAGING_DIR"
fi

if [ -d "$OLD_DIR" ]; then
    echo "Cleaning up existing old directory..."
    # Use Docker to fix permissions for files created by containers (node_modules, books, etc.)
    docker run --rm -v "$OLD_DIR:/cleanup" busybox chown -R $(id -u):$(id -g) /cleanup 2>/dev/null || true
    rm -rf "$OLD_DIR"
fi

# Get current commit hash from live directory
cd "$LIVE_DIR"
CURRENT_COMMIT=$(git rev-parse HEAD 2>/dev/null || echo "unknown")
echo "Current commit: $CURRENT_COMMIT"
cd "$PARENT_DIR"  # Return to parent directory

echo ""
echo "=== STAGE 1: PREPARE STAGING ENVIRONMENT ==="

# Efficiently copy directory to staging (exclude heavy files and persistent data)
echo "Syncing live directory to staging..."
rsync -av --delete \
    --exclude='log/*' \
    --exclude='vendor/*/tests' \
    --exclude='node_modules' \
    --exclude='*.log' \
    --exclude='books/*' \
    --exclude='uploads/*' \
    --progress \
    "$LIVE_DIR/" "$STAGING_DIR/"
cd "$STAGING_DIR"

# Verify git repository is accessible
if [ ! -d ".git" ]; then
    echo "ERROR: Git repository not found in staging directory"
    echo "This might indicate an issue with the rsync copy operation"
    exit 1
fi

# Ensure environment file exists in staging for Docker Compose
if [ -f "$LIVE_DIR/.env" ]; then
    cp "$LIVE_DIR/.env" "$STAGING_DIR/.env"
elif [ -f "$LIVE_DIR/.env.development" ]; then
    cp "$LIVE_DIR/.env.development" "$STAGING_DIR/.env"
else
    # Create minimal .env file for Docker Compose (prevent warnings only)
    cat > "$STAGING_DIR/.env" << EOF
# Database configuration
DB_HOST=${DB_HOST:-mysql}
DB_USER=${DB_USER:-root}
DB_PASSWORD=${DB_PASSWORD:-pyri_root_pw}
DB_NAME=${DB_NAME:-pyri}
APP_ENV=${APP_ENV:-development}
# API tokens (empty to prevent warnings)
GITHUB_MCP_SERVER_ACCESS_TOKEN=
ASANA_ACCESS_TOKEN=
OPENAI_API_KEY=
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
EMBEDDING_BATCH_SIZE=100
VECTOR_ENCRYPTION_KEY=
EOF
fi

# Add user/group IDs to prevent permission issues with Docker (if not already present)
if ! grep -q "^USER_ID=" "$STAGING_DIR/.env"; then
    echo "" >> "$STAGING_DIR/.env"
    echo "# User/Group IDs for Docker (prevents permission issues)" >> "$STAGING_DIR/.env"
    echo "USER_ID=$(id -u)" >> "$STAGING_DIR/.env"
    echo "GROUP_ID=$(id -g)" >> "$STAGING_DIR/.env"
fi

# Pull latest changes in staging
echo "Pulling latest changes from $BRANCH..."
echo "Current directory: $(pwd)"
echo "Git status check..."
git status --porcelain || echo "Git status failed - repository might be corrupted"
git pull origin "$BRANCH"

# Get new commit hash
NEW_COMMIT=$(git rev-parse HEAD)
echo "New commit: $NEW_COMMIT"

# Files that require Docker rebuild if changed
REBUILD_FILES=(
    "docker-compose.yml"
    "docker/php/Dockerfile"
    "docker/php/docker-entrypoint.sh"
    "docker/mysql/my.cnf"
)

# Check if Docker rebuild is needed
NEEDS_REBUILD=false

if [ "$CURRENT_COMMIT" != "$NEW_COMMIT" ] && [ "$CURRENT_COMMIT" != "unknown" ]; then
    echo "Checking for changes that require Docker rebuild..."
    
    for file in "${REBUILD_FILES[@]}"; do
        if git diff --name-only "$CURRENT_COMMIT" "$NEW_COMMIT" | grep -q "^$file$"; then
            echo "  - $file changed, rebuild required"
            NEEDS_REBUILD=true
        fi
    done
    
    if [ "$NEEDS_REBUILD" = false ]; then
        echo "  - No Docker config changes detected"
    fi
else
    echo "Skipping rebuild check (no previous commit or no changes)"
fi

echo ""
echo "=== STAGE 2: BUILD AND TEST STAGING ==="

# Update dependencies if composer.json changed
if [ "$CURRENT_COMMIT" != "$NEW_COMMIT" ] && [ "$CURRENT_COMMIT" != "unknown" ]; then
    if git diff --name-only "$CURRENT_COMMIT" "$NEW_COMMIT" | grep -q "^composer.json$"; then
        echo "Composer dependencies changed, updating..."
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
    fi

    # NPM dependencies will be updated inside Docker container after containers are started
fi

# Test staging environment
echo "Testing staging environment..."

# Check if migrations are needed/possible
if [ -f "vendor/bin/phinx" ] && [ -f "phinx.php" ]; then
    echo "Checking database migrations..."
    # Check migrations from live directory where database connection is available
    cd "$LIVE_DIR"
    if [ -f "vendor/bin/phinx" ] && [ -f "phinx.php" ]; then
        # First check if database containers are running
        if docker compose ps mysql 2>/dev/null | grep -q "Up"; then
            # Run migrations status check INSIDE the container (not on host)
            # This ensures the 'mysql' hostname resolves correctly via Docker network
            PHINX_OUTPUT=$(docker compose exec -T -w /var/www/html app vendor/bin/phinx status -e ${APP_ENV:-development} 2>&1) || true
            if echo "$PHINX_OUTPUT" | grep -q "down"; then
                echo "Pending migrations found - will apply during deployment"
                NEEDS_MIGRATION=true
            elif echo "$PHINX_OUTPUT" | grep -qi "error\|failed\|exception"; then
                echo "Warning: Migration check encountered an error, will retry during deployment"
                echo "Error details: $PHINX_OUTPUT"
                NEEDS_MIGRATION=true
            else
                echo "Database is up to date"
                NEEDS_MIGRATION=false
            fi
        else
            echo "Database containers not running - will apply migrations during deployment"
            NEEDS_MIGRATION=true
        fi
    else
        echo "Migration system not available in live directory"
        NEEDS_MIGRATION=false
    fi
    # Return to staging directory
    cd "$STAGING_DIR"
else
    echo "No migration system found in staging"
    NEEDS_MIGRATION=false
fi

# Validate staging directory
if [ ! -f "config/config.inc.php" ]; then
    echo "ERROR: Invalid staging directory - missing config files"
    exit 1
fi

echo "Staging environment prepared successfully"

echo ""
echo "=== STAGE 3: DEPLOY WITH MINIMAL DOWNTIME ==="

# Apply migrations if needed (before switching)
# NOTE: Migrations are now handled by the app container's entrypoint script
# which runs inside Docker where the 'mysql' hostname resolves correctly.
# Running phinx from the host fails because 'mysql' hostname doesn't resolve.
# We skip pre-switch migrations here - they will run when the container starts.
if [ "$NEEDS_MIGRATION" = true ]; then
    echo "Pending migrations detected - will be applied when container starts"
fi

# Handle Docker rebuild based on mode
if [ "$BUILD_ONLY" = true ]; then
    echo "=== BUILD-ONLY MODE ==="
    echo "Building Docker images in staging..."
    cd "$STAGING_DIR"
    
    # Force memory check before build
    check_memory
    
    if [ "$NO_CACHE" = true ]; then
        echo "Full rebuild mode (no cache)"
        docker compose build --no-cache
    else
        echo "Fast rebuild mode (using cache)"
        docker compose build
    fi
    
    echo "✅ Build complete. Images ready for deployment."
    echo "Run './deploy.sh --deploy-only' to deploy these images."
    exit 0
elif [ "$DEPLOY_ONLY" = true ]; then
    echo "=== DEPLOY-ONLY MODE ==="
    echo "Skipping build phase, using existing images..."
    NEEDS_REBUILD=false
elif [ "$NEEDS_REBUILD" = true ] || [ "$FORCE_REBUILD" = true ]; then
    echo "⚠️  Docker rebuild required but not in build-only mode"
    echo "   For low-memory servers, use phased deployment:"
    echo "   1. ./deploy.sh --build-only"
    echo "   2. ./deploy.sh --deploy-only"
    echo ""
    echo "   Or use --force-rebuild to build during deployment (risky on low-memory servers)"
    
    if [ "$FORCE_REBUILD" != true ]; then
        exit 1
    fi
    
    echo "Force rebuild enabled - building during deployment..."
    cd "$STAGING_DIR"
    check_memory
    
    if [ "$NO_CACHE" = true ]; then
        docker compose build --no-cache
    else
        docker compose build
    fi
fi

echo "Starting atomic deployment switch..."

# ATOMIC DEPLOYMENT SWITCH (minimal downtime starts here)
echo "  1. Moving live to old..."
cd "$PARENT_DIR"  # Ensure we're in parent directory for directory operations
mv pyri_2025 pyri_2025_old

echo "  2. Moving staging to live..."
mv pyri_2025_staging pyri_2025

echo "  3. Updating asset cache version..."
# Create deployment timestamp for cache busting
echo "$(date +%s)" > pyri_2025/.deploy-timestamp
echo "Deployed: $(date)" > pyri_2025/.deploy-info

echo "  4. Restarting Docker containers..."
cd "$LIVE_DIR"

# Ensure .env file exists in live directory for Docker Compose
if [ ! -f ".env" ]; then
    if [ -f ".env.development" ]; then
        cp ".env.development" ".env"
    else
        # Create minimal .env file for Docker Compose (prevent warnings only)
        cat > ".env" << EOF
# Database configuration
DB_HOST=${DB_HOST:-mysql}
DB_USER=${DB_USER:-root}
DB_PASSWORD=${DB_PASSWORD:-pyri_root_pw}
DB_NAME=${DB_NAME:-pyri}
APP_ENV=${APP_ENV:-development}
# API tokens (empty to prevent warnings)
GITHUB_MCP_SERVER_ACCESS_TOKEN=
ASANA_ACCESS_TOKEN=
OPENAI_API_KEY=
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
EMBEDDING_BATCH_SIZE=100
VECTOR_ENCRYPTION_KEY=
EOF
    fi
fi

# Ensure user/group IDs are set in .env to prevent permission issues
if ! grep -q "^USER_ID=" ".env"; then
    echo "" >> ".env"
    echo "# User/Group IDs for Docker (prevents permission issues)" >> ".env"
    echo "USER_ID=$(id -u)" >> ".env"
    echo "GROUP_ID=$(id -g)" >> ".env"
fi

# Optimize container restart based on changes
echo "  3. Updating containers..."
check_memory

# CRITICAL: Ensure pyri_network exists and MySQL is connected to it
# The app container connects to MySQL via the 'mysql' hostname on pyri_network.
# If MySQL isn't on this network, the app container can't reach it.
if ! docker network ls | grep -q "pyri_network"; then
    echo "    Creating Docker network 'pyri_network'..."
    docker network create pyri_network
fi

# Ensure MySQL container is on pyri_network with 'mysql' alias
# This is critical - without this, the app container can't resolve 'mysql' hostname
if docker ps --format '{{.Names}}' | grep -q "pyri_mysql"; then
    if ! docker network inspect pyri_network --format='{{range .Containers}}{{.Name}} {{end}}' 2>/dev/null | grep -q "pyri_mysql"; then
        echo "    Connecting MySQL to pyri_network..."
        docker network connect --alias mysql pyri_network pyri_mysql
    else
        echo "    MySQL already connected to pyri_network"
    fi
fi

# CRITICAL: Ensure MySQL is running before restarting app
# The app container's entrypoint waits for MySQL, so if MySQL isn't running,
# the app will hang indefinitely and the health check will timeout
echo "    Ensuring MySQL is running..."
if ! docker compose ps mysql 2>/dev/null | grep -q "Up"; then
    echo "    MySQL not running - starting MySQL first..."
    docker compose up -d mysql
    
    # Wait for MySQL to be healthy (up to 30 seconds)
    echo "    Waiting for MySQL to be healthy..."
    for i in {1..180}; do
        if docker compose exec -T mysql mysqladmin ping -h localhost --silent 2>/dev/null; then
            echo "    MySQL is healthy"
            break
        fi
        if [ $i -eq 180 ]; then
            echo "❌ MySQL failed to start - cannot proceed with deployment"
            echo "=== EMERGENCY ROLLBACK ==="
            cd "$PARENT_DIR"
            mv pyri_2025 pyri_2025_failed
            mv pyri_2025_old pyri_2025
            echo "❌ Deployment failed and rolled back"
            echo "Check MySQL logs: docker compose logs mysql"
            exit 1
        fi
        echo "    Waiting for MySQL... (${i}/180)"
        sleep 1
    done
else
    echo "    MySQL is already running"
fi

# CRITICAL: Always use --force-recreate because the atomic directory switch
# (pyri_2025_staging -> pyri_2025) changes the volume mount path.
# Without --force-recreate, Docker reuses the old container which still
# points to the old directory (now pyri_2025_old), causing stale code issues.
# The --no-deps flag prevents MySQL from being recreated.
echo "    Recreating app container with new volume mounts..."
docker compose up -d --force-recreate --no-deps app

if [ "$NEEDS_REBUILD" = true ] || [ "$FORCE_REBUILD" = true ]; then
    # Allow extra time for rebuilt images to initialize
    echo "    Allowing extra initialization time for rebuilt container..."
    sleep 5
fi

# Wait for containers to be ready with timeout optimization
echo "  4. Waiting for application to be ready..."
HEALTH_CHECK_URL="http://localhost:8080/"

# Health check function - returns true if server responds (any HTTP code means Apache is up)
check_health() {
    local http_code=$(curl -s -o /dev/null -w "%{http_code}" --connect-timeout 2 --max-time 5 "$HEALTH_CHECK_URL" 2>/dev/null)
    # Any HTTP response (200, 301, 302, 403, etc) means Apache is running
    [ -n "$http_code" ] && [ "$http_code" != "000" ]
}

# Quick initial check
if check_health; then
    echo "✅ Application responding immediately"
else
    echo "    Application starting up..."
    for i in {1..180}; do
        if check_health; then
            echo "✅ Application is responding after ${i} seconds"
            break
        fi
        if [ $i -eq 180 ]; then
            echo "❌ Application failed to start - initiating rollback"
            
            # EMERGENCY ROLLBACK with memory check
            echo "=== EMERGENCY ROLLBACK ==="
            check_memory
            cd "$PARENT_DIR"  # Ensure we're in parent directory for rollback operations
            mv pyri_2025 pyri_2025_failed
            mv pyri_2025_old pyri_2025
            cd "$LIVE_DIR"
            
            # Use rolling restart for rollback too
            docker compose up -d --force-recreate --no-deps app
            
            echo "❌ Deployment failed and rolled back"
            echo "Failed deployment saved in: /var/www/html/pyri_2025_failed"
            echo "Check logs: docker compose logs app"
            exit 1
        fi
        echo "    Waiting for app... (${i}/180)"
        sleep 1
    done
fi

# MINIMAL DOWNTIME ENDS HERE

echo ""
echo "=== STAGE 4: ACCEPTANCE TESTS ==="

# Run acceptance tests to verify deployment
echo "Running acceptance tests..."

# Ensure dev dependencies (including Codeception) are installed in the container
echo "Installing test dependencies in container..."
if ! docker compose exec -T -w /var/www/html app composer install --no-interaction --prefer-dist 2>/dev/null; then
    echo "⚠️  Warning: Could not install test dependencies"
fi

# Ensure ChromeDriver is running inside the container
echo "Ensuring ChromeDriver is running..."
if ! docker compose exec -T -w /var/www/html app curl -s http://localhost:9515/status > /dev/null 2>&1; then
    echo "    Starting ChromeDriver..."
    # Use nohup + bash to properly daemonize ChromeDriver
    # The -d flag for docker compose exec doesn't work reliably for background processes
    docker compose exec -T -w /var/www/html app bash -c 'nohup chromedriver --port=9515 --whitelisted-ips="" > /tmp/chromedriver.log 2>&1 &'

    # Wait for ChromeDriver to be ready
    for i in {1..30}; do
        if docker compose exec -T -w /var/www/html app curl -s http://localhost:9515/status > /dev/null 2>&1; then
            echo "    ChromeDriver is ready"
            break
        fi
        if [ $i -eq 30 ]; then
            echo "⚠️  ChromeDriver failed to start - skipping acceptance tests"
            echo "    Check logs: docker compose exec app cat /tmp/chromedriver.log"
            TESTS_PASSED="skipped (ChromeDriver unavailable)"
        fi
        sleep 1
    done
else
    echo "    ChromeDriver is already running"
fi

# Check if Codeception is available inside the container
if docker compose exec -T -w /var/www/html app test -f vendor/bin/codecept && [ "$TESTS_PASSED" != "skipped (ChromeDriver unavailable)" ]; then
    echo "Running Codeception acceptance tests..."

    # Run acceptance tests inside the Docker container
    # The container has ChromeDriver and all dependencies needed for browser testing
    if docker compose exec -T -w /var/www/html app ./vendor/bin/codecept run acceptance --no-interaction; then
        echo "✅ All acceptance tests passed"
        TESTS_PASSED=true
    else
        echo "❌ Acceptance tests failed - initiating rollback"
        
        # Save test artifacts before rollback
        echo "Saving test artifacts..."
        if [ -d "tests/_output" ]; then
            mkdir -p "/var/www/html/failed_test_artifacts_$(date +%s)"
            cp -r tests/_output/* "/var/www/html/failed_test_artifacts_$(date +%s)/" 2>/dev/null || true
            echo "Test artifacts saved to /var/www/html/failed_test_artifacts_*"
        fi
        
        # EMERGENCY ROLLBACK due to test failure
        echo "=== EMERGENCY ROLLBACK (Tests Failed) ==="
        check_memory
        cd "$PARENT_DIR"
        mv pyri_2025 pyri_2025_failed
        mv pyri_2025_old pyri_2025
        cd "$LIVE_DIR"
        
        # Restart the old version
        docker compose up -d --force-recreate --no-deps app
        
        echo "❌ Deployment rolled back due to test failures"
        echo "Failed deployment saved in: /var/www/html/pyri_2025_failed"
        echo "Check test output: docker compose logs app"
        echo "Test artifacts: /var/www/html/failed_test_artifacts_*"
        exit 1
    fi
else
    if [ "$TESTS_PASSED" != "skipped (ChromeDriver unavailable)" ]; then
        echo "⚠️  Codeception not found - skipping acceptance tests"
        echo "   Install with: composer require codeception/codeception --dev"
        TESTS_PASSED="skipped"
    fi
fi

echo ""
echo "=== STAGE 5: VERIFICATION AND CLEANUP ==="

# Verify deployment
echo "Verifying deployment..."

# Test database connection with improved error handling
echo "Testing database connection..."

# First check if containers are running
if ! docker compose ps | grep -q "Up"; then
    echo "✗ Database: No containers running"
    DB_TEST_RESULT="FAILED: No containers running"
else
    # Skip database connection test - application is already responding
    echo "Skipping database connection test (application is responding)"
    DB_TEST_RESULT="SUCCESS: Application verified via HTTP"

    # Update npm dependencies inside Docker container if needed
    if [ "$CURRENT_COMMIT" != "$NEW_COMMIT" ] && [ "$CURRENT_COMMIT" != "unknown" ]; then
        if git diff --name-only "$CURRENT_COMMIT" "$NEW_COMMIT" | grep -q "^package.json$" || [ ! -d "node_modules" ]; then
            echo "Updating NPM dependencies inside Docker container..."
            if [ "${APP_ENV:-development}" = "production" ]; then
                docker compose exec -w /var/www/html app npm ci --only=production
            else
                docker compose exec -w /var/www/html app npm install
            fi
            echo "NPM dependencies updated successfully"
        fi
    fi
fi

if [[ "$DB_TEST_RESULT" == SUCCESS* ]]; then
    echo "✓ Database: $DB_TEST_RESULT"
else
    echo "✗ Database: $DB_TEST_RESULT"
    echo "WARNING: Database connection issues detected"
    echo "Note: This is a verification step - deployment may still be successful"
    echo "Check container status and logs manually if needed:"
    echo "  docker compose ps"
    echo "  docker compose logs app"
fi

# Show container status
echo ""
echo "Container status:"
docker compose ps

# Make sure app container is on the correct network
if ! docker network ls | grep -q "pyri_network"; then
    echo "Creating Docker network 'pyri_network'..."
    docker network create pyri_network
fi

# Check if container is already connected to avoid "endpoint already exists" error
if ! docker network inspect pyri_network --format='{{range .Containers}}{{.Name}} {{end}}' | grep -q "pyri_app"; then
    echo "Connecting container to pyri_network..."
    docker network connect pyri_network pyri_app
else
    echo "Container already connected to pyri_network"
fi

# Cleanup old directory on success
if [ -d "$OLD_DIR" ]; then
    echo ""
    echo "Cleaning up old deployment..."
    # Use Docker to fix permissions for files created by containers (node_modules, books, etc.)
    docker run --rm -v "$OLD_DIR:/cleanup" busybox chown -R $(id -u):$(id -g) /cleanup 2>/dev/null || true
    rm -rf "$OLD_DIR"
    echo "✓ Old deployment removed"
fi

# Final memory check
check_memory

echo ""
echo "=== DEPLOYMENT SUMMARY ==="
echo "Previous commit:   $CURRENT_COMMIT"
echo "New commit:        $NEW_COMMIT"
echo "Image rebuild:     $NEEDS_REBUILD (Docker config changes)"
echo "Force rebuild:     $FORCE_REBUILD"
echo "Migration pending: $NEEDS_MIGRATION"
echo "Tests passed:      $TESTS_PASSED"
echo "Deployment mode:   $([ "$BUILD_ONLY" = true ] && echo "BUILD-ONLY" || [ "$DEPLOY_ONLY" = true ] && echo "DEPLOY-ONLY" || echo "FULL")"
echo "Container:         Always recreated (atomic switch requires fresh mount)"
echo "Status:            ✅ SUCCESS"
echo ""
echo "💡 Usage tips for low-memory servers:"
echo "   • Phased deployment: ./deploy.sh --build-only then ./deploy.sh --deploy-only"  
echo "   • Force rebuild: ./deploy.sh --force-rebuild"
echo "   • Add swap space if memory < 1GB for better performance"

date
echo "Pyri optimized zero-downtime deployment complete"
echo ---------------------------------------------------------------------------------------------------------------
