# Codex Prompt: Step 12 - Wire Web App to Lattice API

Copy and paste this entire prompt into Codex.

---

## Task

Update the PHP web application to call the Lattice API in `apps/ai/` instead of the old persona service.

**Linear Ticket:** PYR-131

---

## Context

We migrated the Lattice code from `persona/` to `apps/ai/` in Steps 8-11. The Lattice API router is now mounted at `/lattice` prefix in the AI service. This step updates the PHP clients to call the new endpoints.

**Key Change:**
- Old: `PERSONA_SERVICE_HOST` (http://persona-app:8000) with `/api/v1/` prefix
- New: `DSPY_SERVICE_URL` (http://pyri-ai:8001) with `/lattice/` prefix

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

## Files to Modify

### 1. Update LatticeClient.php

Edit `apps/web/components/journey2/LatticeClient.php`:

**A. Update constructor (lines 27-32):**

Change from:
```php
public function __construct(?string $baseUrl = null, int $timeout = 30) {
    $this->baseUrl = $baseUrl
        ?? (defined('PERSONA_SERVICE_HOST') ? PERSONA_SERVICE_HOST : null)
        ?? getenv('PERSONA_SERVICE_URL')
        ?: 'http://persona-app:8000';
    $this->timeout = $timeout;
}
```

To:
```php
public function __construct(?string $baseUrl = null, int $timeout = 30) {
    $this->baseUrl = $baseUrl
        ?? (defined('DSPY_SERVICE_URL') ? DSPY_SERVICE_URL : null)
        ?? getenv('DSPY_SERVICE_URL')
        ?: 'http://pyri-ai:8001';
    $this->timeout = $timeout;
}
```

**B. Update ALL endpoint paths:**

Replace all occurrences of `/api/v1/` with `/lattice/`:

```bash
# Run these sed commands:
sed -i '' 's|/api/v1/users/|/lattice/users/|g' apps/web/components/journey2/LatticeClient.php
sed -i '' 's|/api/v1/lattice/|/lattice/|g' apps/web/components/journey2/LatticeClient.php
```

Or manually update each endpoint:
- Line 46: `/api/v1/lattice/health` → `/lattice/health`
- Line 60: `/api/v1/users/{$userId}/lattice` → `/lattice/users/{$userId}/lattice`
- Line 72: `/api/v1/users/{$userId}/lattice/{$canonicalName}` → `/lattice/users/{$userId}/lattice/{$canonicalName}`
- And all other endpoints...

**C. Update docstrings:**

- Line 2: Change "Persona Lattice Service" to "AI Service Lattice API"
- Line 5: Change "Lattice Graph Service API in Persona" to "Lattice Graph API in AI Service"
- Line 266: Change "Persona Lattice Service" to "AI Service"

### 2. Update knowledge-graph---query.php

Edit `apps/web/api/knowledge-graph---query.php`:

**Replace the getUserGraph function (lines 72-238) with:**

```php
/**
 * Get complete user knowledge graph from AI service
 */
function getUserGraph($userId)
{
    flog(LEVEL_INFO, "getUserGraph called for user_id: {$userId}", 'api');

    // Initialize response structure
    $graphData = [
        'nodes' => [],
        'relationships' => [],
        'topics' => [],
        'insights' => [],
        'sources' => [],
        'graphUrl' => null
    ];

    try {
        // Use LatticeClient to call AI service
        require_once __DIR__ . '/../components/journey2/LatticeClient.php';

        $latticeClient = new \Pyri\Journey2\LatticeClient();

        // Get lattice nodes
        $latticeResponse = $latticeClient->getUserLattice($userId);

        // Transform lattice nodes to graph format
        if (isset($latticeResponse['nodes']) && is_array($latticeResponse['nodes'])) {
            foreach ($latticeResponse['nodes'] as $node) {
                $graphData['nodes'][] = [
                    'id' => $node['uuid'] ?? '',
                    'name' => $node['display_name'] ?? $node['canonical_name'] ?? 'Unknown',
                    'type' => 'lattice_node',
                    'properties' => [
                        'sensitivity' => $node['sensitivity'] ?? 0,
                        'bandwidth' => $node['bandwidth'] ?? 0,
                        'automaticity' => $node['automaticity'] ?? 0,
                        'precision' => $node['precision'] ?? 0,
                        'latency' => $node['latency'] ?? 0,
                    ],
                    'confidence' => $node['confidence'] ?? 0,
                    'source_session_id' => $node['source_session_id'] ?? null,
                    'created_at' => $node['created_at'] ?? null,
                    'updated_at' => $node['updated_at'] ?? null,
                ];
            }
        }

        // Try to get shadow graph targets for additional nodes
        // Use a recent session or default session ID
        try {
            // Get active shadow targets (these show as [Target] nodes in the UI)
            $shadowResponse = $latticeClient->getShadowGraph($userId, 'latest', 'active');
            if (isset($shadowResponse['targets']) && is_array($shadowResponse['targets'])) {
                foreach ($shadowResponse['targets'] as $target) {
                    $graphData['nodes'][] = [
                        'id' => $target['uuid'] ?? '',
                        'name' => '[Target] ' . ($target['display_name'] ?? $target['canonical_name'] ?? 'Unknown'),
                        'type' => 'pyri_target',
                        'properties' => [
                            'predicted_sensitivity' => $target['predicted_sensitivity'] ?? 0,
                            'predicted_bandwidth' => $target['predicted_bandwidth'] ?? 0,
                            'predicted_automaticity' => $target['predicted_automaticity'] ?? 0,
                            'predicted_precision' => $target['predicted_precision'] ?? 0,
                            'predicted_latency' => $target['predicted_latency'] ?? 0,
                        ],
                        'status' => $target['status'] ?? 'active',
                        'importance' => $target['importance'] ?? 'should_grasp',
                    ];
                }
            }
        } catch (\Exception $e) {
            // Shadow graph is optional - don't fail if not available
            flog(LEVEL_DEBUG, "Shadow graph not available: " . $e->getMessage(), 'api');
        }

        // Build pagination info
        $graphData['pagination'] = [
            'next_cursor' => null,
            'has_more' => false,
            'total_count' => count($graphData['nodes'])
        ];

        // Note: topics, insights, sources are not yet available from the migrated API
        // The Knowledge Graph UI will still work - sidebar sections will just be empty

        flog(LEVEL_DEBUG, "Successfully fetched graph data: " . count($graphData['nodes']) . " nodes", 'api');

        sendJsonResponse([
            'success' => true,
            'data' => $graphData
        ]);

    } catch (Exception $e) {
        flog(LEVEL_ERROR, 'Error fetching lattice data: ' . $e->getMessage(), 'api');
        throw $e;
    }
}
```

**Remove the old Persona client imports** (lines 87-126 in original):
- Remove the `require_once __DIR__ . '/../vendor/autoload.php';` for Persona
- Remove the `$personaConfig` and `$personaApi` setup
- Remove the `$personaResponse = $personaApi->getGraphUiDataApiV1UsersUserIdGraphUiDataGet(...)` call

---

## Acceptance Criteria

- [ ] `LatticeClient.php` uses `DSPY_SERVICE_URL` instead of `PERSONA_SERVICE_HOST`
- [ ] All endpoint paths changed from `/api/v1/` to `/lattice/`
- [ ] `knowledge-graph---query.php` uses `LatticeClient` instead of Persona client
- [ ] Health check works via LatticeClient
- [ ] getUserLattice returns nodes from AI service
- [ ] Knowledge Graph API returns data successfully

---

## Self-Test Commands

After completing the task, run these commands and report the output:

```bash
echo "=== 1. Verify LatticeClient uses DSPY_SERVICE_URL ==="
grep -n "DSPY_SERVICE_URL" apps/web/components/journey2/LatticeClient.php

echo "=== 2. Verify NO persona references in LatticeClient ==="
grep -c "PERSONA_SERVICE" apps/web/components/journey2/LatticeClient.php || echo "0 (good)"
grep -c "/api/v1/" apps/web/components/journey2/LatticeClient.php || echo "0 (good)"

echo "=== 3. Verify endpoint paths use /lattice/ prefix ==="
grep -n "/lattice/users" apps/web/components/journey2/LatticeClient.php | head -5

echo "=== 4. Verify knowledge-graph uses LatticeClient ==="
grep -n "LatticeClient" apps/web/api/knowledge-graph---query.php

echo "=== 5. Test LatticeClient health check ==="
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$client = new \Pyri\Journey2\LatticeClient();
try {
    \$health = \$client->healthCheck();
    print_r(\$health);
} catch (Exception \$e) {
    echo 'Health check failed: ' . \$e->getMessage() . PHP_EOL;
}
"

echo "=== 6. Test getUserLattice ==="
docker exec pyri_web_2026_codex php -r "
require_once '/var/www/html/config/config.inc.php';
require_once '/var/www/html/components/journey2/LatticeClient.php';
\$client = new \Pyri\Journey2\LatticeClient();
try {
    \$lattice = \$client->getUserLattice('1');
    echo 'Total nodes: ' . (\$lattice['total_count'] ?? 0) . PHP_EOL;
} catch (Exception \$e) {
    echo 'getUserLattice failed: ' . \$e->getMessage() . PHP_EOL;
}
"

echo "=== 7. Test Knowledge Graph API ==="
curl -s "http://localhost:8091/api/knowledge-graph---query?action=get_user_graph" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | python3 -c "import sys,json; d=json.load(sys.stdin); print('Success:', d.get('success')); print('Nodes:', len(d.get('data',{}).get('nodes',[])))"
```

---

## Do NOT

- Do NOT delete the persona service or its configuration
- Do NOT modify the AI service (it's working correctly)
- Do NOT use Claude's containers (ports 8090, 8003, 3309)

---

## Completion Report

When done, respond with:

1. **Files modified:** List each file with changes made
2. **Self-test output:** Paste the output of all 7 self-test commands
3. **Errors:** Any errors encountered and how you resolved them
4. **Status:** "Step 12 complete, ready for architect verification"

The Master Architect (Claude Code) will verify your work using browser tests before approving.
