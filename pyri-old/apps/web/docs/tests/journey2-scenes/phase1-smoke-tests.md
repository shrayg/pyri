# Phase 1: Smoke Tests for Journey 2

## Purpose

Verify all services are operational before attempting browser-based scene tests. These tests are **prerequisites** — if any fail, Phase 2 scene tests should not run.

## Test Environment

- **Pyri App**: `http://localhost:8080` (port 8080, not 80)
- **Persona Service**: `http://localhost:8002` (port 8002, not 8000)
- **DSPy Service**: `http://localhost:8001`
- **Auth Token**: `test-jwt-token-for-puppeteer`
- **User ID**: `1`
- **Test Book**: Use any book with chapters available in the system

**Note**: Docker port mappings may vary by environment. Check `docker ps` for actual ports.

## Test Categories

### 1. Docker Container Health

**Test 1.1: All containers running**
```bash
docker ps --format "{{.Names}}" | grep -E "(pyri_app|pyri_mysql|pyri-chat|persona-app|persona-neo4j)" | wc -l
# Expected: 5 (all containers present)
```

**Test 1.2: Container health status**
```bash
docker inspect --format='{{.Name}}: {{.State.Health.Status}}' $(docker ps -q) 2>/dev/null || echo "No health checks configured"
```

### 2. Service Health Endpoints

**Test 2.1: Pyri main app**
```bash
curl -s -o /dev/null -w "%{http_code}" http://localhost/api/health
# Expected: 200
```

**Test 2.2: Persona Lattice Service**
```bash
curl -s -o /dev/null -w "%{http_code}" http://localhost:8000/health
# Expected: 200
```

**Test 2.3: DSPy Microservice**
```bash
curl -s -o /dev/null -w "%{http_code}" http://localhost:8001/health
# Expected: 200
```

**Test 2.4: Neo4j connectivity (via Persona)**
```bash
curl -s http://localhost:8000/api/v1/lattice/health | jq -r '.neo4j'
# Expected: "connected"
```

### 3. Journey 2 Session API

**Test 3.1: Start session**
```bash
curl -s -X POST "http://localhost/api/journey2/session?action=start" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "Content-Type: application/json" \
  -H "User-Agent: Puppeteer" \
  -d '{"book_id": 1, "chapter_id": 1}' | jq '.status, .session_id'
# Expected: "initializing", non-null session_id
```

**Test 3.2: Get session status**
```bash
# Using session_id from 3.1
curl -s "http://localhost/api/journey2/session?action=status&session_id=SESSION_ID" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | jq '.status'
# Expected: "initializing" or "preparing" or "ready"
```

### 4. DSPy Module Endpoints

**Test 4.1: Chapter PreRead endpoint exists**
```bash
curl -s -X POST "http://localhost:8001/dspy/chapter-preread" \
  -H "Content-Type: application/json" \
  -d '{"chapter_text": "Test chapter content about entropy and life.", "user_sketch": {}}' \
  | jq 'keys'
# Expected: Should return JSON with expected keys (even if error, confirms endpoint exists)
```

**Test 4.2: Response generation endpoint exists**
```bash
curl -s -X POST "http://localhost:8001/dspy/response" \
  -H "Content-Type: application/json" \
  -d '{
    "trigger_type": "highlight",
    "trigger_content": "Life is a rebellion against entropy",
    "chapter_context": "Chapter about thermodynamics",
    "user_lattice": [],
    "conversation_history": []
  }' | jq 'keys'
# Expected: Should return JSON (confirms endpoint exists)
```

**Test 4.3: Target delta endpoint exists**
```bash
curl -s -X POST "http://localhost:8001/dspy/target-delta" \
  -H "Content-Type: application/json" \
  -d '{"chapter_preread": {}, "user_lattice": []}' | jq 'keys'
# Expected: Should return JSON (confirms endpoint exists)
```

### 5. Lattice Service CRUD

**Test 5.1: Get user lattice**
```bash
curl -s "http://localhost:8000/api/v1/users/1/lattice" | jq 'type'
# Expected: "array" (empty or with nodes)
```

**Test 5.2: Create lattice node**
```bash
curl -s -X POST "http://localhost:8000/api/v1/users/1/lattice/update" \
  -H "Content-Type: application/json" \
  -d '{
    "canonical_name": "smoke_test_node",
    "properties": {
      "sensitivity": 0.5,
      "bandwidth": 0.5,
      "automaticity": 0.5,
      "precision": 0.5,
      "latency": 0.5
    },
    "source": "smoke_test"
  }' | jq '.success'
# Expected: true
```

**Test 5.3: Verify node created**
```bash
curl -s "http://localhost:8000/api/v1/users/1/lattice/smoke_test_node" | jq '.name'
# Expected: "smoke_test_node"
```

**Test 5.4: Shadow graph endpoint**
```bash
curl -s "http://localhost:8000/api/v1/users/1/shadow-graph" | jq 'type'
# Expected: "array"
```

### 6. Database Connectivity

**Test 6.1: MySQL connection**
```bash
docker exec pyri_mysql_claude mysql -u root -ppyri_root_pw pyri -e "SELECT 1" 2>/dev/null && echo "MySQL: OK"
# Expected: "MySQL: OK"
```

**Test 6.2: Journey 2 tables exist**
```bash
docker exec pyri_mysql_claude mysql -u root -ppyri_root_pw pyri -e "SHOW TABLES LIKE 'journey2%'" 2>/dev/null | wc -l
# Expected: >= 4 (journey2_sessions, journey2_behavioral_signals, journey2_session_transcripts, journey2_user_sketches)
```

## Execution Script

Create a runner that executes all tests and produces a JSON report:

```bash
#!/bin/bash
# phase1-smoke-runner.sh

RESULTS_FILE="phase1-smoke-results.json"
PASS_COUNT=0
FAIL_COUNT=0

echo "{\"tests\": [" > $RESULTS_FILE

run_test() {
    local name="$1"
    local cmd="$2"
    local expected="$3"

    result=$(eval "$cmd" 2>&1)

    if [[ "$result" == *"$expected"* ]]; then
        status="pass"
        ((PASS_COUNT++))
    else
        status="fail"
        ((FAIL_COUNT++))
    fi

    echo "{\"name\": \"$name\", \"status\": \"$status\", \"result\": \"$result\"}," >> $RESULTS_FILE
}

# Run tests...
run_test "docker_containers" "docker ps --format '{{.Names}}' | grep -c pyri" "3"
# ... etc

echo "], \"summary\": {\"pass\": $PASS_COUNT, \"fail\": $FAIL_COUNT}}" >> $RESULTS_FILE
```

## Pass Criteria

- **All 6 categories must pass** to proceed to Phase 2
- Any failure in categories 1-2 (infrastructure) = STOP, fix infrastructure
- Any failure in categories 3-6 (application) = Document bug, may proceed with caution

## Artifacts

- `phase1-smoke-results.json` — Test results
- `phase1-smoke.log` — Full execution log with timestamps and response bodies
