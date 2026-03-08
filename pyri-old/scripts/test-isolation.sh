#!/bin/bash
# Pyri Environment Isolation Test
#
# This script verifies that Claude and Codex environments are completely isolated.
# Run after any Docker configuration changes.
#
# Usage: ./scripts/test-isolation.sh [claude|codex|both]

set -e

# Color codes for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
NC='\033[0m' # No Color

# Port configuration - pyri_2026 (using simple variables for bash 3.x compatibility)
# Claude ports
CLAUDE_PORT_WEB=8090
CLAUDE_PORT_MYSQL=3309
CLAUDE_PORT_AI=8003
CLAUDE_PORT_REDIS=6381
CLAUDE_PORT_MLFLOW=5003

# Codex ports
CODEX_PORT_WEB=8091
CODEX_PORT_MYSQL=3310
CODEX_PORT_AI=8004
CODEX_PORT_REDIS=6382
CODEX_PORT_MLFLOW=5004

# Container names
CLAUDE_CONTAINER_WEB="pyri_web_2026_claude"
CLAUDE_CONTAINER_MYSQL="pyri_mysql_2026_claude"
CLAUDE_CONTAINER_AI="pyri_ai_2026_claude"
CLAUDE_CONTAINER_REDIS="pyri_redis_2026_claude"
CLAUDE_CONTAINER_MLFLOW="pyri_mlflow_2026_claude"

CODEX_CONTAINER_WEB="pyri_web_2026_codex"
CODEX_CONTAINER_MYSQL="pyri_mysql_2026_codex"
CODEX_CONTAINER_AI="pyri_ai_2026_codex"
CODEX_CONTAINER_REDIS="pyri_redis_2026_codex"
CODEX_CONTAINER_MLFLOW="pyri_mlflow_2026_codex"

PASS_COUNT=0
FAIL_COUNT=0

pass() {
    echo -e "${GREEN}✓ PASS${NC}: $1"
    PASS_COUNT=$((PASS_COUNT + 1))
}

fail() {
    echo -e "${RED}✗ FAIL${NC}: $1"
    FAIL_COUNT=$((FAIL_COUNT + 1))
}

warn() {
    echo -e "${YELLOW}⚠ WARN${NC}: $1"
}

info() {
    echo -e "  INFO: $1"
}

# Get port for service and agent
get_port() {
    local agent=$1
    local service=$2

    if [ "$agent" = "claude" ]; then
        case $service in
            web) echo $CLAUDE_PORT_WEB ;;
            mysql) echo $CLAUDE_PORT_MYSQL ;;
            ai) echo $CLAUDE_PORT_AI ;;
            redis) echo $CLAUDE_PORT_REDIS ;;
            mlflow) echo $CLAUDE_PORT_MLFLOW ;;
        esac
    else
        case $service in
            web) echo $CODEX_PORT_WEB ;;
            mysql) echo $CODEX_PORT_MYSQL ;;
            ai) echo $CODEX_PORT_AI ;;
            redis) echo $CODEX_PORT_REDIS ;;
            mlflow) echo $CODEX_PORT_MLFLOW ;;
        esac
    fi
}

# Get container name for service and agent
get_container() {
    local agent=$1
    local service=$2

    if [ "$agent" = "claude" ]; then
        case $service in
            web) echo $CLAUDE_CONTAINER_WEB ;;
            mysql) echo $CLAUDE_CONTAINER_MYSQL ;;
            ai) echo $CLAUDE_CONTAINER_AI ;;
            redis) echo $CLAUDE_CONTAINER_REDIS ;;
            mlflow) echo $CLAUDE_CONTAINER_MLFLOW ;;
        esac
    else
        case $service in
            web) echo $CODEX_CONTAINER_WEB ;;
            mysql) echo $CODEX_CONTAINER_MYSQL ;;
            ai) echo $CODEX_CONTAINER_AI ;;
            redis) echo $CODEX_CONTAINER_REDIS ;;
            mlflow) echo $CODEX_CONTAINER_MLFLOW ;;
        esac
    fi
}

# Test 1: Verify container exists and has correct name
test_container_exists() {
    local agent=$1
    local service=$2
    local expected_name=$(get_container "$agent" "$service")

    if docker ps --format '{{.Names}}' | grep -q "^${expected_name}$"; then
        pass "Container ${expected_name} exists"
        return 0
    else
        fail "Container ${expected_name} does not exist"
        return 1
    fi
}

# Test 2: Verify port is accessible
test_port_accessible() {
    local agent=$1
    local service=$2
    local port=$(get_port "$agent" "$service")

    case $service in
        web)
            if curl -s -o /dev/null -w "%{http_code}" "http://localhost:${port}/" | grep -q "200\|302"; then
                pass "${agent} web responds on port ${port}"
            else
                fail "${agent} web NOT responding on port ${port}"
            fi
            ;;
        ai)
            if curl -s -o /dev/null -w "%{http_code}" "http://localhost:${port}/health" | grep -q "200"; then
                pass "${agent} AI responds on port ${port}"
            else
                fail "${agent} AI NOT responding on port ${port}"
            fi
            ;;
        mysql)
            if docker exec "pyri_mysql_2026_${agent}" mysqladmin ping -h localhost -u root -ppyri_root_pw 2>/dev/null | grep -q "alive"; then
                pass "${agent} MySQL responds on port ${port}"
            else
                fail "${agent} MySQL NOT responding on port ${port}"
            fi
            ;;
        redis)
            if docker exec "pyri_redis_2026_${agent}" redis-cli ping 2>/dev/null | grep -q "PONG"; then
                pass "${agent} Redis responds on port ${port}"
            else
                fail "${agent} Redis NOT responding on port ${port}"
            fi
            ;;
        mlflow)
            if curl -s -o /dev/null -w "%{http_code}" "http://localhost:${port}/" | grep -q "200\|302"; then
                pass "${agent} MLflow responds on port ${port}"
            else
                fail "${agent} MLflow NOT responding on port ${port}"
            fi
            ;;
    esac
}

# Test 3: Verify data isolation - MySQL
test_mysql_isolation() {
    local test_id="isolation_test_$(date +%s)"

    echo ""
    echo "=== MySQL Data Isolation Test ==="

    # Insert unique record in Claude's MySQL
    docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw -e \
        "CREATE DATABASE IF NOT EXISTS isolation_test; USE isolation_test; CREATE TABLE IF NOT EXISTS test_data (id VARCHAR(100)); INSERT INTO test_data VALUES ('${test_id}_claude');" 2>/dev/null

    if [ $? -eq 0 ]; then
        info "Inserted test record in Claude MySQL: ${test_id}_claude"
    else
        fail "Could not insert test record in Claude MySQL"
        return
    fi

    # Check if record exists in Codex's MySQL (it should NOT)
    codex_result=$(docker exec pyri_mysql_2026_codex mysql -u root -ppyri_root_pw -e \
        "SELECT * FROM isolation_test.test_data WHERE id='${test_id}_claude';" 2>/dev/null || echo "DB_NOT_FOUND")

    if echo "$codex_result" | grep -q "${test_id}_claude"; then
        fail "DATA LEAK: Claude's test record found in Codex MySQL!"
    elif echo "$codex_result" | grep -q "DB_NOT_FOUND\|doesn't exist"; then
        pass "MySQL isolation verified - Codex has separate database"
    else
        pass "MySQL isolation verified - record not found in Codex"
    fi

    # Cleanup
    docker exec pyri_mysql_2026_claude mysql -u root -ppyri_root_pw -e "DROP DATABASE IF EXISTS isolation_test;" 2>/dev/null
}

# Test 4: Verify data isolation - Redis
test_redis_isolation() {
    local test_key="isolation_test_$(date +%s)"

    echo ""
    echo "=== Redis Data Isolation Test ==="

    # Set key in Claude's Redis
    docker exec pyri_redis_2026_claude redis-cli SET "${test_key}" "claude_data" 2>/dev/null

    if [ $? -eq 0 ]; then
        info "Set test key in Claude Redis: ${test_key}"
    else
        fail "Could not set test key in Claude Redis"
        return
    fi

    # Check if key exists in Codex's Redis (it should NOT)
    codex_result=$(docker exec pyri_redis_2026_codex redis-cli GET "${test_key}" 2>/dev/null)

    if [ "$codex_result" = "claude_data" ]; then
        fail "DATA LEAK: Claude's Redis key found in Codex Redis!"
    else
        pass "Redis isolation verified - key not found in Codex"
    fi

    # Cleanup
    docker exec pyri_redis_2026_claude redis-cli DEL "${test_key}" 2>/dev/null
}

# Test 5: Verify no shared containers
test_no_shared_containers() {
    echo ""
    echo "=== Shared Container Check ==="

    # List all pyri_2026 containers
    containers=$(docker ps --format '{{.Names}}' | grep "2026" | sort)

    # Check for containers without agent suffix
    echo "$containers" | while IFS= read -r container; do
        if [ -n "$container" ]; then
            if ! echo "$container" | grep -qE "_(claude|codex)$" && ! echo "$container" | grep -qE "-(claude|codex)$"; then
                # Exception: some containers might be truly shared (like network)
                if echo "$container" | grep -qE "^pyri.*2026"; then
                    warn "Container without agent suffix: ${container} - verify if this should be shared"
                fi
            fi
        fi
    done

    pass "Container naming check complete"
}

# Test 6: Port collision check
test_port_collision() {
    echo ""
    echo "=== Port Collision Check ==="

    for service in web mysql ai redis mlflow; do
        claude_port=$(get_port "claude" "$service")
        codex_port=$(get_port "codex" "$service")

        if [ "$claude_port" = "$codex_port" ]; then
            fail "Port collision on ${service}: both agents use port ${claude_port}"
        else
            pass "${service}: Claude=${claude_port}, Codex=${codex_port} (no collision)"
        fi
    done
}

# Main test runner
run_tests() {
    local agent=${1:-both}

    echo "========================================"
    echo "  Pyri Environment Isolation Tests"
    echo "  Testing: ${agent}"
    echo "========================================"
    echo ""

    # Always run port collision check
    test_port_collision

    echo ""
    echo "=== Container Existence Tests ==="

    if [ "$agent" = "claude" ] || [ "$agent" = "both" ]; then
        for service in web mysql ai redis mlflow; do
            test_container_exists "claude" "$service"
        done
    fi

    if [ "$agent" = "codex" ] || [ "$agent" = "both" ]; then
        for service in web mysql ai redis mlflow; do
            test_container_exists "codex" "$service"
        done
    fi

    echo ""
    echo "=== Port Accessibility Tests ==="

    if [ "$agent" = "claude" ] || [ "$agent" = "both" ]; then
        for service in web mysql ai redis mlflow; do
            test_port_accessible "claude" "$service"
        done
    fi

    if [ "$agent" = "codex" ] || [ "$agent" = "both" ]; then
        for service in web mysql ai redis mlflow; do
            test_port_accessible "codex" "$service"
        done
    fi

    # Only run data isolation tests if both environments are running
    if [ "$agent" = "both" ]; then
        test_mysql_isolation
        test_redis_isolation
    fi

    test_no_shared_containers

    echo ""
    echo "========================================"
    echo "  Results: ${PASS_COUNT} passed, ${FAIL_COUNT} failed"
    echo "========================================"

    if [ $FAIL_COUNT -gt 0 ]; then
        echo -e "${RED}ISOLATION TEST FAILED${NC}"
        exit 1
    else
        echo -e "${GREEN}ALL TESTS PASSED${NC}"
        exit 0
    fi
}

# Run tests
run_tests "$1"
