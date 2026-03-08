# Step 13: Verify Full Scene 1 with Lattice Integration

## Objective

Perform comprehensive end-to-end verification that Scene 1 (Reading Session) works correctly with the migrated Lattice code in `apps/ai/`. **This includes stopping the old persona service to prove we're using the monorepo code.**

This is the final step of the consolidation - if this passes with persona stopped, the migration is complete.

---

## CRITICAL: Stop Legacy Persona Service First

**Before running any tests, stop the old persona service:**

```bash
# Stop persona containers
docker stop persona-app 2>/dev/null || echo "persona-app not running"
docker stop persona_app 2>/dev/null || echo "persona_app not running"

# Verify stopped
docker ps | grep persona || echo "No persona containers running (good)"
```

If tests pass WITHOUT persona running, we've proven the monorepo code is being used.

---

## Context (For Codex)

We have completed:
- Steps 1-5: Monorepo structure, AI service, web app migration
- Steps 8-11: Lattice code migration (schema, database, service, API router)
- Step 12: Wire PHP to call Lattice API in AI service

This step verifies everything works together end-to-end.

---

## What Scene 1 Tests

Scene 1 is the core reading experience from Journey 2:

1. **Session Start**: User opens a book, session is created
2. **Objective Inference**: Pyri infers a reading objective
3. **Chapter PreRead**: Pyri pre-reads chapter content (extracts concepts)
4. **Target Delta**: Pyri creates shadow graph (what user should learn)
5. **User Interaction**: User reads, highlights, asks questions
6. **Lattice Updates**: User's mental model is updated based on interactions
7. **Session End**: Summary shows what was learned vs. missed

---

## Verification Steps

### 1. Health Checks

Verify all services are healthy:

```bash
echo "=== AI Service Health ==="
curl -s http://localhost:8004/health | python3 -m json.tool

echo "=== Web App Health ==="
curl -s http://localhost:8091/api/health | python3 -m json.tool

echo "=== Lattice API Health ==="
curl -s http://localhost:8004/lattice/health | python3 -m json.tool
```

Expected:
- AI service: `status: healthy`, `neo4j_connected: true`
- Web app: responds with status
- Lattice health: `neo4j_connected: true`

### 2. Lattice Data Verification

Verify Lattice data is accessible:

```bash
echo "=== Get User Lattice ==="
curl -s "http://localhost:8004/lattice/users/1/lattice" | python3 -c "
import sys, json
data = json.load(sys.stdin)
print('User ID:', data.get('user_id'))
print('Total nodes:', data.get('total_count'))
if data.get('nodes'):
    print('First node:', data['nodes'][0].get('display_name'))
"

echo "=== Get Shadow Graph ==="
curl -s "http://localhost:8004/lattice/users/1/shadow-graph?session_id=latest" | python3 -c "
import sys, json
data = json.load(sys.stdin)
print('Session ID:', data.get('session_id'))
print('Total targets:', data.get('total_count', len(data.get('targets', []))))
"
```

### 3. PHP LatticeClient Verification

Verify PHP can call Lattice API:

```bash
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';

\$client = new \Pyri\Journey2\LatticeClient();

// Test health
echo '=== Health Check ===' . PHP_EOL;
try {
    \$health = \$client->healthCheck();
    echo 'Neo4j connected: ' . (\$health['neo4j_connected'] ? 'true' : 'false') . PHP_EOL;
} catch (Exception \$e) {
    echo 'Health check failed: ' . \$e->getMessage() . PHP_EOL;
}

// Test getUserLattice
echo PHP_EOL . '=== User Lattice ===' . PHP_EOL;
try {
    \$lattice = \$client->getUserLattice('1');
    echo 'Total nodes: ' . \$lattice['total_count'] . PHP_EOL;
} catch (Exception \$e) {
    echo 'getUserLattice failed: ' . \$e->getMessage() . PHP_EOL;
}
"
```

### 4. Knowledge Graph UI Verification

Verify Knowledge Graph page loads data:

```bash
echo "=== Knowledge Graph API ==="
curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "
import sys, json
data = json.load(sys.stdin)
print('Success:', data.get('success'))
print('Nodes:', len(data.get('data', {}).get('nodes', [])))
"
```

### 5. Objective Inference Verification

Verify objectives can be generated:

```bash
echo "=== Objective Inference ==="
curl -s -X POST "http://localhost:8004/dspy/objective-inference" \
  -H "Content-Type: application/json" \
  -d '{
    "book_title": "A Brief History of Intelligence",
    "book_description": "How evolution shaped the brain",
    "user_areas": ["AI", "Cognitive Science", "Building Pyri"]
  }' | python3 -m json.tool
```

### 6. Reading Interface Browser Test

This requires manual browser testing or Playwright script:

1. Navigate to `http://localhost:8091/reading-interface?book_id=25`
2. Set auth: `localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer'); localStorage.setItem('user_id', '1');`
3. Reload page
4. Click "Generate" in Objectives panel
5. Verify objective appears
6. Highlight some text
7. Verify Pyri responds in Ask Pyri panel

---

## Acceptance Criteria

All of the following must pass:

- [ ] AI service health shows `neo4j_connected: true`
- [ ] `GET /lattice/users/1/lattice` returns 35+ nodes
- [ ] PHP `LatticeClient->getUserLattice('1')` returns nodes
- [ ] Knowledge Graph API returns nodes from AI service
- [ ] Objective inference generates valid objectives
- [ ] Reading Interface loads without errors
- [ ] Generate button creates an objective
- [ ] Highlights trigger Pyri responses (if Response module is wired)

---

## Self-Test Commands (For Codex)

Run all verifications:

```bash
echo "============================================"
echo "SCENE 1 VERIFICATION - FULL TEST SUITE"
echo "============================================"

echo ""
echo "=== 1. AI Service Health ==="
curl -s http://localhost:8004/health | python3 -c "
import sys, json
d = json.load(sys.stdin)
print('Status:', d.get('status'))
print('Neo4j:', d.get('neo4j_connected'))
print('MLflow:', d.get('mlflow_connected'))
"

echo ""
echo "=== 2. Lattice API Endpoints ==="
curl -s "http://localhost:8004/lattice/users/1/lattice" | python3 -c "
import sys, json
d = json.load(sys.stdin)
print('Lattice nodes:', d.get('total_count', 0))
"

echo ""
echo "=== 3. PHP LatticeClient ==="
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$c = new \Pyri\Journey2\LatticeClient();
\$l = \$c->getUserLattice('1');
echo 'PHP Lattice nodes: ' . \$l['total_count'] . PHP_EOL;
"

echo ""
echo "=== 4. Knowledge Graph API ==="
curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "
import sys, json
d = json.load(sys.stdin)
print('Success:', d.get('success'))
print('Graph nodes:', len(d.get('data',{}).get('nodes',[])))
"

echo ""
echo "=== 5. Objective Inference ==="
curl -s -X POST "http://localhost:8004/dspy/objective-inference" \
  -H "Content-Type: application/json" \
  -d '{"book_title":"Test Book","book_description":"Test description","user_areas":["AI"]}' | python3 -c "
import sys, json
d = json.load(sys.stdin)
obj = d.get('objective', '')[:50]
print('Objective generated:', 'Yes' if obj else 'No')
if obj: print('Preview:', obj + '...')
"

echo ""
echo "============================================"
echo "VERIFICATION COMPLETE"
echo "============================================"
```

---

## Browser Test Script (Optional)

If you have Playwright/Puppeteer available:

```javascript
// /tmp/playwright-test-scene1.js
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({ headless: false });
  const page = await browser.newPage();

  // Set auth
  await page.goto('http://localhost:8091');
  await page.evaluate(() => {
    localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
    localStorage.setItem('user_id', '1');
  });

  // Navigate to reading interface
  await page.goto('http://localhost:8091/reading-interface?book_id=25');
  await page.waitForLoadState('networkidle');

  // Take screenshot
  await page.screenshot({ path: '/tmp/scene1-loaded.png', fullPage: true });
  console.log('Screenshot saved to /tmp/scene1-loaded.png');

  // Click Generate button
  const generateBtn = page.locator('text=Generate').first();
  if (await generateBtn.isVisible()) {
    await generateBtn.click();
    await page.waitForTimeout(3000);
    await page.screenshot({ path: '/tmp/scene1-objective.png', fullPage: true });
    console.log('Objective screenshot saved');
  }

  await browser.close();
})();
```

---

## Do NOT

- Do NOT modify any code in this step (it's verification only)
- Do NOT skip any verification step
- Do NOT mark complete if any test fails
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Port Reference (Codex)

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_codex` | 8091 |
| AI/DSPy | `pyri_ai_2026_codex` | 8004 |
| MySQL | `pyri_mysql_2026_codex` | 3310 |

---

## Completion Report

When done, respond with:

1. **Test Results:** Pass/Fail for each verification step
2. **Self-test output:** Full output of the test suite
3. **Browser test:** Screenshot descriptions or manual test results
4. **Errors:** Any failures and their details
5. **Status:**
   - If all pass: "Step 13 complete - CONSOLIDATION MIGRATION COMPLETE"
   - If any fail: "Step 13 FAILED - [list of failures]"

---

## After Step 13 Passes

When this step passes, the consolidation is complete:

1. ✅ Monorepo structure (apps/web + apps/ai)
2. ✅ All Journey 2 modules in apps/ai
3. ✅ Lattice code migrated to apps/ai
4. ✅ PHP calls Lattice API in apps/ai
5. ✅ Scene 1 works end-to-end

**Next steps after consolidation:**
- Archive old repos (`pyri_2025_chat/`, `gutendex-docker/`)
- Update CI/CD pipelines
- Continue Journey 2 feature development
