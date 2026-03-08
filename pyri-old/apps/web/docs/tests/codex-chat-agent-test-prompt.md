# Codex Prompt: Chat Agent E2E Testing with Playwright

## Task Overview

You will test the newly implemented Pyri Chat Agent feature using Playwright MCP. This feature adds an agentic chat to the reading interface that can search book content, search the web, and query the user's knowledge graph.

## Step 1: Environment Setup

### 1.1 Pull Latest Code

```bash
cd /Volumes/D_D/dev/Pyri_Claude/pyri_2026
git fetch origin
git checkout main
git pull origin main
```

### 1.2 Start Docker Services

```bash
# Start all services (Codex uses different ports than Claude)
docker compose -f docker-compose.yml -f docker-compose.codex.yml up -d

# Wait for services to be healthy
sleep 30
```

### 1.3 Verify Services Are Running

```bash
# Web service
curl -s http://localhost:8091/api/health | head -20

# AI service health
curl -s http://localhost:8004/health

# Chat endpoint health
curl -s http://localhost:8004/chat/health
```

**Expected chat health response:**
```json
{"status":"healthy","tools":["vector_search","web_search","lattice_search"]}
```

If chat health fails, the AI service may need a rebuild:
```bash
docker compose -f docker-compose.yml -f docker-compose.codex.yml build ai-2026-codex
docker compose -f docker-compose.yml -f docker-compose.codex.yml up -d ai-2026-codex
```

### 1.4 Verify Test Session Exists

```bash
curl -s "http://localhost:8091/api/journey2/session?action=status&session_id=j2-20260128-5057118ec9b522de" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer"
```

If session not found, create one:
```bash
curl -X POST "http://localhost:8091/api/journey2/session?action=start" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" \
  -H "Content-Type: application/json" \
  -d '{"book_id": 25}'
```

---

## Step 2: Test Execution with Playwright MCP

### Test Configuration

- **Base URL**: `http://localhost:8091` (Codex port)
- **Book ID**: 25 ("A Brief History of Intelligence")
- **Test URL**: `http://localhost:8091/reading-interface?book_id=25`
- **Auth Token**: `test-jwt-token-for-puppeteer`
- **User ID**: `1`

### Test Authentication Setup

Before each test, set authentication in localStorage:
```javascript
await page.evaluate(() => {
  localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
  localStorage.setItem('user_id', '1');
});
await page.reload();
```

---

## Step 3: Execute Test Cases

### Important Notes

1. **Timeouts**: Chat responses can take 10-30 seconds. Set `timeout: 60000` for response waits.
2. **Network Monitoring**: Monitor requests to `/api/journey2/chat` to capture response JSON.
3. **Response Verification**: The response JSON contains `routing` and `tools_used` fields to verify.

---

### Test Case 1: Pattern Layer → Vector Search

**Purpose**: Verify pattern matching routes book queries correctly

**Steps**:
1. Navigate to `http://localhost:8091/reading-interface?book_id=25`
2. Set auth tokens (see above)
3. Reload page
4. Wait for page to load
5. Click on "Ask Pyri" tab (may need to click "Show Right Panel" first if panel is hidden)
6. Find input field with placeholder "Type a message..."
7. Enter: `What does the book say about neurons?`
8. Click "Send message" button
9. Wait for response (up to 60 seconds)
10. Capture the network response from `/api/journey2/chat`

**Expected Results**:
- HTTP Status: 200
- Response JSON:
  ```json
  {
    "success": true,
    "data": {
      "tools_used": ["vector_search"],
      "routing": {
        "layer_used": "pattern",
        "confidence": 0.95
      }
    }
  }
  ```
- Chat panel shows a response about neurons/brains from the book

**Pass Criteria**:
- `tools_used` contains `"vector_search"`
- `routing.layer_used` is `"pattern"` OR `routing.confidence >= 0.9`
- Response text appears in chat panel

---

### Test Case 2: Pattern Layer → Web Search

**Purpose**: Verify pattern matching routes web queries correctly

**Steps**:
1. Navigate to reading interface (or continue from previous test)
2. Ensure Ask Pyri tab is open
3. Enter: `Search online for the latest AI research news`
4. Click Send
5. Wait for response
6. Capture network response

**Expected Results**:
- HTTP Status: 200
- Response JSON:
  ```json
  {
    "success": true,
    "data": {
      "tools_used": ["web_search"],
      "routing": {
        "layer_used": "pattern",
        "confidence": 0.95
      }
    }
  }
  ```
- Response either shows web results OR states "web search not configured" (if BRAVE_API_KEY missing)

**Pass Criteria**:
- `tools_used` contains `"web_search"`
- `routing.layer_used` is `"pattern"` OR `routing.confidence >= 0.9`

---

### Test Case 3: Pattern Layer → Lattice Search

**Purpose**: Verify pattern matching routes "my knowledge" queries correctly

**Steps**:
1. Navigate to reading interface
2. Ensure Ask Pyri tab is open
3. Enter: `What do I know about thermodynamics?`
4. Click Send
5. Wait for response
6. Capture network response

**Expected Results**:
- HTTP Status: 200
- Response JSON:
  ```json
  {
    "success": true,
    "data": {
      "tools_used": ["lattice_search"],
      "routing": {
        "layer_used": "pattern",
        "confidence": 0.95
      }
    }
  }
  ```
- Response references user's knowledge (or says nothing found yet)

**Pass Criteria**:
- `tools_used` contains `"lattice_search"`
- `routing.layer_used` is `"pattern"` OR `routing.confidence >= 0.9`

---

### Test Case 4: Embedding Layer → No Tool (Conversational)

**Purpose**: Verify conversational queries don't trigger tools

**Steps**:
1. Navigate to reading interface
2. Ensure Ask Pyri tab is open
3. Enter: `Hello, how are you today?`
4. Click Send
5. Wait for response
6. Capture network response

**Expected Results**:
- HTTP Status: 200
- Response JSON:
  ```json
  {
    "success": true,
    "data": {
      "tools_used": [],
      "routing": {
        "layer_used": "embedding"
      }
    }
  }
  ```
- Response is friendly/conversational, mentions being Pyri or a reading companion

**Pass Criteria**:
- `tools_used` is empty array `[]`
- Response is conversational (not a tool-based answer)

---

### Test Case 5: Embedding/LLM Layer → Vector Search (Ambiguous)

**Purpose**: Verify ambiguous queries (without pattern keywords) route via embedding or LLM fallback

**Steps**:
1. Navigate to reading interface
2. Ensure Ask Pyri tab is open
3. Enter: `How does Bennett describe the earliest organisms?`
4. Click Send
5. Wait for response
6. Capture network response

**Expected Results**:
- HTTP Status: 200
- Response JSON should show:
  - `routing.layer_used: "embedding"` OR `"llm"` (NOT "pattern")
  - `tools_used` contains `"vector_search"`

**Pass Criteria**:
- `routing.layer_used` is `"embedding"` OR `"llm"` (either is acceptable)
- `tools_used` contains `"vector_search"`

**Note**: Ambiguous queries may use LLM fallback if embedding confidence is below 0.7 threshold. This is working as designed.

---

### Test Case 6: Multi-Tool Query (Comparison)

**Purpose**: Verify comparison queries trigger multiple tools via LLM routing

**Steps**:
1. Navigate to reading interface
2. Ensure Ask Pyri tab is open
3. Enter: `Compare what the book says about reward systems with current neuroscience research online`
4. Click Send
5. Wait for response (may take longer due to LLM routing + multiple tool execution)
6. Capture network response

**Expected Results**:
- HTTP Status: 200
- Response JSON should show:
  ```json
  {
    "data": {
      "tools_used": ["vector_search", "web_search"],
      "routing": {
        "layer_used": "llm"
      }
    }
  }
  ```

**Pass Criteria**:
- `routing.layer_used` is `"llm"` (multi-intent detection bypassed pattern matching)
- `tools_used` contains BOTH `"vector_search"` AND `"web_search"`

**Note**: This query contains both "book says" and "online" - the router should detect this as a multi-intent comparison query and use LLM routing to select both tools.

---

## Step 4: Test Results Summary

After completing all tests, create a summary:

```markdown
# Chat Agent E2E Test Results

| Test | Query | Expected Tool | Actual Tool | Expected Layer | Actual Layer | Status |
|------|-------|---------------|-------------|----------------|--------------|--------|
| TC1 | "What does the book say about neurons?" | vector_search | ? | pattern | ? | ? |
| TC2 | "Search online for latest AI news" | web_search | ? | pattern | ? | ? |
| TC3 | "What do I know about thermodynamics?" | lattice_search | ? | pattern | ? | ? |
| TC4 | "Hello, how are you today?" | [] (none) | ? | embedding | ? | ? |
| TC5 | "How does Bennett describe earliest organisms?" | vector_search | ? | embedding | ? | ? |
| TC6 | "Compare book with current research" | multiple | ? | llm | ? | ? |

## Issues Found
- (list any bugs or unexpected behaviors)

## Screenshots
- (attach screenshots of chat responses if possible)
```

---

## Troubleshooting

### Chat endpoint returns 404
- Verify AI service is running: `docker ps | grep ai`
- Check AI service logs: `docker logs pyri_ai_2026_codex --tail 50`

### Chat returns "Session not found"
- Create a new session (see Step 1.4)
- Use the new session_id in subsequent tests

### Chat returns PHP error
- Check web container logs: `docker logs pyri_web_2026_codex --tail 50`
- The `journey2_objectives` table may not exist (this is handled gracefully)

### Web search returns "not configured"
- This is expected if BRAVE_API_KEY is not set
- Test still passes if `tools_used` shows `web_search`

### Lattice search returns empty
- This is expected if user has no prior knowledge nodes
- Test passes if `tools_used` shows `lattice_search`

### Response timeout
- Increase timeout to 90 seconds
- AI service may be processing multiple requests
- Check AI service health: `curl http://localhost:8004/health`

---

## Port Reference (Codex Environment)

| Service | Port |
|---------|------|
| Web | 8091 |
| MySQL | 3310 |
| AI/DSPy | 8004 |
| Redis | 6382 |
| PostgreSQL | 5434 |

Do NOT use Claude ports (8090, 3309, 8003, etc.)
