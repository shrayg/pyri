# Step 12: Wire Web App to Lattice API in apps/ai/

## Objective

Update the PHP web application to call the Lattice API endpoints in `apps/ai/` instead of the old `persona/` service. This completes the migration by routing all Lattice traffic through the consolidated AI service.

---

## Context (For Codex)

We migrated the Lattice code from `persona/` to `apps/ai/` in Steps 8-11. The Lattice API router is now mounted at `/lattice` prefix in the AI service. This step updates the PHP clients to call the new endpoints.

**Current State:**
- `LatticeClient.php` calls `PERSONA_SERVICE_HOST` (http://persona-app:8000)
- Endpoints like `/api/v1/users/{user_id}/lattice`
- Knowledge Graph UI calls persona service via PHP API

**Target State:**
- `LatticeClient.php` calls AI service (DSPY_SERVICE_URL)
- Endpoints like `/lattice/users/{user_id}/lattice`
- Knowledge Graph UI routes through AI service

---

## Files to Modify

### 1. Update LatticeClient.php

Edit `apps/web/components/journey2/LatticeClient.php`:

**Change the constructor (lines 27-32) from:**
```php
public function __construct(?string $baseUrl = null, int $timeout = 30) {
    $this->baseUrl = $baseUrl
        ?? (defined('PERSONA_SERVICE_HOST') ? PERSONA_SERVICE_HOST : null)
        ?? getenv('PERSONA_SERVICE_URL')
        ?: 'http://persona-app:8000';
    $this->timeout = $timeout;
}
```

**To:**
```php
public function __construct(?string $baseUrl = null, int $timeout = 30) {
    $this->baseUrl = $baseUrl
        ?? (defined('DSPY_SERVICE_URL') ? DSPY_SERVICE_URL : null)
        ?? getenv('DSPY_SERVICE_URL')
        ?: 'http://pyri-ai:8001';
    $this->timeout = $timeout;
}
```

**Update ALL endpoint paths** - Change `/api/v1` to `/lattice`:

| Old Endpoint | New Endpoint |
|--------------|--------------|
| `/api/v1/lattice/health` | `/lattice/health` |
| `/api/v1/users/{$userId}/lattice` | `/lattice/users/{$userId}/lattice` |
| `/api/v1/users/{$userId}/lattice/query` | `/lattice/users/{$userId}/lattice/query` |
| `/api/v1/users/{$userId}/lattice/{$canonicalName}` | `/lattice/users/{$userId}/lattice/{$canonicalName}` |
| `/api/v1/users/{$userId}/lattice/update` | `/lattice/users/{$userId}/lattice/update` |
| `/api/v1/users/{$userId}/shadow-graph` | `/lattice/users/{$userId}/shadow-graph` |
| `/api/v1/users/{$userId}/delta-report` | `/lattice/users/{$userId}/delta-report` |
| `/api/v1/users/{$userId}/gaps` | `/lattice/users/{$userId}/gaps` |
| `/api/v1/users/{$userId}/lattice/{$canonicalName}/evolution` | `/lattice/users/{$userId}/lattice/{$canonicalName}/evolution` |

Use sed or manual find/replace:
```bash
sed -i '' 's|/api/v1/users/|/lattice/users/|g' apps/web/components/journey2/LatticeClient.php
sed -i '' 's|/api/v1/lattice/|/lattice/|g' apps/web/components/journey2/LatticeClient.php
```

**Update the docstrings** to reference "AI Service" instead of "Persona":
- Line 2-6: Change "Persona Lattice Service" to "AI Service Lattice API"
- Line 266: Change "Persona Lattice Service" to "AI Service"

### 2. Update environment-constants.php (Optional)

If you want a separate constant for Lattice (recommended for clarity), add to `apps/web/config/environment-constants.php` after line 85:

```php
// Lattice API (now in AI service)
define('LATTICE_SERVICE_URL', Environment::get('LATTICE_SERVICE_URL', DSPY_SERVICE_URL));
```

Then update `LatticeClient.php` constructor to use `LATTICE_SERVICE_URL`.

### 3. Update knowledge-graph---query.php

The Knowledge Graph UI currently calls persona service directly. We need to update it to call the AI service.

Edit `apps/web/api/knowledge-graph---query.php`:

**Option A (Recommended): Use LatticeClient**

Replace the persona API call in `getUserGraph()` function (lines 86-138) with:

```php
try {
    // Use LatticeClient to call AI service
    require_once __DIR__ . '/../components/journey2/LatticeClient.php';

    $latticeClient = new \Pyri\Journey2\LatticeClient();
    $latticeResponse = $latticeClient->getUserLattice($userId);

    // Transform to UI format
    $graphData['nodes'] = $latticeResponse['nodes'] ?? [];
    $graphData['pagination'] = [
        'next_cursor' => null,
        'has_more' => false,
        'total_count' => $latticeResponse['total_count'] ?? count($graphData['nodes'])
    ];

    // For now, topics/insights/sources remain empty until we add those endpoints
    // The Knowledge Graph UI will still work - it just won't show the sidebar data

    flog(LEVEL_DEBUG, "Successfully fetched graph data: " . count($graphData['nodes']) . " nodes", 'api');

    sendJsonResponse([
        'success' => true,
        'data' => $graphData
    ]);
} catch (Exception $e) {
    flog(LEVEL_ERROR, 'Error fetching lattice data: ' . $e->getMessage(), 'api');
    throw $e;
}
```

**Note:** The Knowledge Graph UI currently expects `topics`, `insights`, `sources` from persona's `/graph-ui-data` endpoint. The migrated Lattice API doesn't have these yet. For now, return empty arrays - the graph will still display nodes.

---

## Acceptance Criteria

- [ ] `LatticeClient.php` uses `DSPY_SERVICE_URL` instead of `PERSONA_SERVICE_HOST`
- [ ] All endpoint paths changed from `/api/v1/` to `/lattice/`
- [ ] Knowledge Graph UI loads data from AI service
- [ ] `GET /api/knowledge-graph---query?action=get_user_graph` returns nodes from AI service
- [ ] No references to `PERSONA_SERVICE_HOST` in LatticeClient.php
- [ ] No references to `/api/v1/` in LatticeClient.php

---

## Self-Test Commands (For Codex)

```bash
echo "=== 1. Verify LatticeClient uses DSPY_SERVICE_URL ==="
grep -n "DSPY_SERVICE_URL" apps/web/components/journey2/LatticeClient.php

echo "=== 2. Verify NO persona references in LatticeClient ==="
grep -c "PERSONA_SERVICE" apps/web/components/journey2/LatticeClient.php || echo "0 (good)"
grep -c "/api/v1/" apps/web/components/journey2/LatticeClient.php || echo "0 (good)"

echo "=== 3. Verify endpoint paths use /lattice/ prefix ==="
grep -n "/lattice/users" apps/web/components/journey2/LatticeClient.php | head -5

echo "=== 4. Test LatticeClient health check ==="
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$client = new \Pyri\Journey2\LatticeClient();
\$health = \$client->healthCheck();
print_r(\$health);
"

echo "=== 5. Test getUserLattice ==="
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$client = new \Pyri\Journey2\LatticeClient();
\$lattice = \$client->getUserLattice('1');
echo 'Total nodes: ' . (\$lattice['total_count'] ?? 0) . PHP_EOL;
"

echo "=== 6. Test Knowledge Graph API ==="
curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "import sys,json; d=json.load(sys.stdin); print('Nodes:', len(d.get('data',{}).get('nodes',[])))"
```

---

## Do NOT

- Do NOT delete the old persona service yet (it may still be needed for other features)
- Do NOT modify the AI service endpoints (they're working correctly)
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Port Reference (Codex)

| Service | Container Name | Port |
|---------|----------------|------|
| Web | `pyri_web_2026_codex` | 8091 |
| AI/DSPy | `pyri_ai_2026_codex` | 8004 |
| MySQL | `pyri_mysql_2026_codex` | 3310 |

---

## After Completion

Report back with:
1. Output of all self-test commands
2. Any errors encountered
3. Confirmation: "Step 12 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Verify the files are updated
2. Test API endpoints
3. Run browser test on Knowledge Graph UI
4. Approve or request fixes
