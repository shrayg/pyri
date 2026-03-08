# Codex Prompt: Step 13 - Verify Full Scene 1 (Final Verification)

Copy and paste this entire prompt into Codex.

---

## Task

Perform comprehensive end-to-end verification that Scene 1 works correctly with the migrated Lattice code in `apps/ai/`. **This includes stopping the old persona service to prove we're using the monorepo code.**

**Linear Ticket:** PYR-132

---

## Context

We have completed:
- Steps 1-5: Monorepo structure, AI service, web app migration
- Steps 8-11: Lattice code migration (schema, database, service, API router)
- Step 12: Wire PHP to call Lattice API in AI service

This step verifies everything works WITHOUT the old persona service running.

---

## Your Environment (Codex)

**IMPORTANT:** Use Codex-specific containers:

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_codex` | 8091 |
| AI/DSPy | `pyri_ai_2026_codex` | 8004 |
| MySQL | `pyri_mysql_2026_codex` | 3310 |

**DO NOT use Claude's containers** (8090, 8003, 3309).

---

## CRITICAL: Stop Legacy Persona Service

**Before running tests, stop the old persona service to prove we're using monorepo code:**

```bash
echo "=== Stopping legacy persona service ==="
docker stop persona-app 2>/dev/null || echo "persona-app not running"
docker stop persona_app 2>/dev/null || echo "persona_app not running"

echo "=== Verify persona is stopped ==="
docker ps | grep persona || echo "No persona containers running (good)"

echo "=== Verify AI service is still running ==="
docker ps | grep pyri_ai_2026_codex
```

If persona service is not running and tests still pass, we've proven the monorepo code is being used.

---

## Verification Steps

### Step 1: Health Checks

```bash
echo "============================================"
echo "STEP 1: HEALTH CHECKS"
echo "============================================"

echo ""
echo "=== AI Service Health (port 8004) ==="
curl -s http://localhost:8004/health | python3 -m json.tool

echo ""
echo "=== Lattice API Health ==="
curl -s http://localhost:8004/lattice/health 2>/dev/null || echo "Lattice health endpoint not found (check router)"
```

Expected:
- AI service: `status: healthy`, `neo4j_connected: true`

### Step 2: Lattice API Verification

```bash
echo "============================================"
echo "STEP 2: LATTICE API VERIFICATION"
echo "============================================"

echo ""
echo "=== Get User Lattice ==="
curl -s "http://localhost:8004/lattice/users/1/lattice" | python3 -c "
import sys, json
data = json.load(sys.stdin)
print('User ID:', data.get('user_id'))
print('Total nodes:', data.get('total_count'))
if data.get('nodes') and len(data['nodes']) > 0:
    print('First node:', data['nodes'][0].get('display_name', data['nodes'][0].get('canonical_name')))
    print('SUCCESS: Lattice API working')
else:
    print('WARNING: No nodes returned')
"

echo ""
echo "=== Get Shadow Graph ==="
curl -s "http://localhost:8004/lattice/users/1/shadow-graph?session_id=latest" | python3 -c "
import sys, json
try:
    data = json.load(sys.stdin)
    print('Targets:', data.get('total_count', len(data.get('targets', []))))
except:
    print('No shadow graph for session=latest (expected if no recent session)')
"
```

### Step 3: PHP LatticeClient Verification

```bash
echo "============================================"
echo "STEP 3: PHP LATTICECLIENT VERIFICATION"
echo "============================================"

docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';

\$client = new \Pyri\Journey2\LatticeClient();

echo '=== Testing LatticeClient ===' . PHP_EOL;

// Test getUserLattice
try {
    \$lattice = \$client->getUserLattice('1');
    echo 'Total nodes: ' . \$lattice['total_count'] . PHP_EOL;
    if (\$lattice['total_count'] > 0) {
        echo 'SUCCESS: PHP LatticeClient working' . PHP_EOL;
    }
} catch (Exception \$e) {
    echo 'FAILED: ' . \$e->getMessage() . PHP_EOL;
    exit(1);
}
"
```

### Step 4: Knowledge Graph API Verification

```bash
echo "============================================"
echo "STEP 4: KNOWLEDGE GRAPH API VERIFICATION"
echo "============================================"

curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "
import sys, json
data = json.load(sys.stdin)
success = data.get('success')
nodes = len(data.get('data', {}).get('nodes', []))
print('Success:', success)
print('Graph nodes:', nodes)
if success and nodes > 0:
    print('SUCCESS: Knowledge Graph API working')
else:
    print('WARNING: No nodes returned')
"
```

### Step 5: Objective Inference Verification

```bash
echo "============================================"
echo "STEP 5: OBJECTIVE INFERENCE VERIFICATION"
echo "============================================"

curl -s -X POST "http://localhost:8004/dspy/objective-inference" \
  -H "Content-Type: application/json" \
  -d '{
    "book_title": "A Brief History of Intelligence",
    "book_description": "How evolution shaped the brain and what it means for AI",
    "user_areas": ["AI", "Cognitive Science", "Building Pyri"]
  }' | python3 -c "
import sys, json
data = json.load(sys.stdin)
obj = data.get('objective', '')
if obj:
    print('Objective generated: Yes')
    print('Preview:', obj[:80] + '...')
    print('SUCCESS: Objective inference working')
else:
    print('FAILED: No objective generated')
"
```

### Step 6: Full Test Summary

```bash
echo "============================================"
echo "STEP 6: FULL TEST SUMMARY"
echo "============================================"

echo ""
echo "Checking all services are using monorepo code..."
echo ""

# Verify persona is NOT running
if docker ps | grep -q persona; then
    echo "WARNING: Persona container is still running!"
    echo "Tests may be using legacy code instead of monorepo"
else
    echo "✅ Persona container stopped"
fi

# Check AI service
if curl -s http://localhost:8004/health | grep -q "healthy"; then
    echo "✅ AI service healthy"
else
    echo "❌ AI service not healthy"
fi

# Check Neo4j connection
if curl -s http://localhost:8004/health | grep -q '"neo4j_connected": true'; then
    echo "✅ Neo4j connected via AI service"
else
    echo "❌ Neo4j not connected"
fi

# Check Lattice API
if curl -s "http://localhost:8004/lattice/users/1/lattice" | grep -q "total_count"; then
    echo "✅ Lattice API responding"
else
    echo "❌ Lattice API not responding"
fi

# Check PHP client
if docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$c = new \Pyri\Journey2\LatticeClient();
\$l = \$c->getUserLattice('1');
echo \$l['total_count'] > 0 ? 'OK' : 'FAIL';
" | grep -q "OK"; then
    echo "✅ PHP LatticeClient working"
else
    echo "❌ PHP LatticeClient failed"
fi

echo ""
echo "============================================"
```

---

## Acceptance Criteria

All of the following must pass **WITH PERSONA SERVICE STOPPED**:

- [ ] Persona container is NOT running
- [ ] AI service health shows `neo4j_connected: true`
- [ ] `GET /lattice/users/1/lattice` returns 30+ nodes
- [ ] PHP `LatticeClient->getUserLattice('1')` returns nodes
- [ ] Knowledge Graph API returns nodes
- [ ] Objective inference generates valid objectives

---

## Self-Test Commands

Run the complete verification suite:

```bash
echo "============================================"
echo "SCENE 1 FINAL VERIFICATION"
echo "Proving monorepo code is being used"
echo "============================================"

# Stop persona first
echo ""
echo ">>> Stopping legacy persona service..."
docker stop persona-app 2>/dev/null || true
docker stop persona_app 2>/dev/null || true

# Wait for it to stop
sleep 2

# Verify stopped
echo ""
echo ">>> Verifying persona is stopped..."
if docker ps | grep -q persona; then
    echo "ERROR: Persona still running"
    exit 1
else
    echo "OK: Persona stopped"
fi

# Run all tests
echo ""
echo ">>> Running verification tests..."

echo ""
echo "TEST 1: AI Service Health"
curl -s http://localhost:8004/health | python3 -c "
import sys, json
d = json.load(sys.stdin)
neo4j = d.get('neo4j_connected', False)
print('  Neo4j connected:', neo4j)
print('  RESULT:', 'PASS' if neo4j else 'FAIL')
"

echo ""
echo "TEST 2: Lattice API"
curl -s "http://localhost:8004/lattice/users/1/lattice" | python3 -c "
import sys, json
d = json.load(sys.stdin)
count = d.get('total_count', 0)
print('  Nodes:', count)
print('  RESULT:', 'PASS' if count > 0 else 'FAIL')
"

echo ""
echo "TEST 3: PHP LatticeClient"
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$c = new \Pyri\Journey2\LatticeClient();
\$l = \$c->getUserLattice('1');
echo '  Nodes: ' . \$l['total_count'] . PHP_EOL;
echo '  RESULT: ' . (\$l['total_count'] > 0 ? 'PASS' : 'FAIL') . PHP_EOL;
"

echo ""
echo "TEST 4: Knowledge Graph API"
curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "
import sys, json
d = json.load(sys.stdin)
success = d.get('success', False)
nodes = len(d.get('data',{}).get('nodes',[]))
print('  Success:', success)
print('  Nodes:', nodes)
print('  RESULT:', 'PASS' if success and nodes > 0 else 'FAIL')
"

echo ""
echo "TEST 5: Objective Inference"
curl -s -X POST "http://localhost:8004/dspy/objective-inference" \
  -H "Content-Type: application/json" \
  -d '{"book_title":"Test","book_description":"Test","user_areas":["AI"]}' | python3 -c "
import sys, json
d = json.load(sys.stdin)
obj = d.get('objective', '')
print('  Objective:', 'Generated' if obj else 'None')
print('  RESULT:', 'PASS' if obj else 'FAIL')
"

echo ""
echo "============================================"
echo "VERIFICATION COMPLETE"
echo "============================================"
```

---

## Do NOT

- Do NOT start the persona service during tests
- Do NOT modify any code (this is verification only)
- Do NOT skip the "stop persona" step
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Persona Status:** Confirm persona container was stopped before tests
2. **Test Results:** Pass/Fail for each of the 5 tests
3. **Self-test output:** Full output of the test suite
4. **Status:**
   - If ALL tests pass with persona stopped: **"Step 13 COMPLETE - CONSOLIDATION MIGRATION VERIFIED"**
   - If any test fails: **"Step 13 FAILED - [list failures]"**

---

## What This Proves

If all tests pass with persona stopped:

1. ✅ Lattice code in `apps/ai/` is being used (not persona)
2. ✅ PHP clients call the correct endpoints
3. ✅ Neo4j connection works via AI service
4. ✅ The monorepo consolidation is complete

**The migration is done. Old repos can be archived.**
