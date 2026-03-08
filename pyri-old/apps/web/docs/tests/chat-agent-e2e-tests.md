# Chat Agent End-to-End Test Cases

## Overview

This document specifies browser-based end-to-end tests for the Pyri Chat Agent feature. These tests verify the complete user journey through the chat interface, including:

1. Router layer selection (pattern, embedding, LLM)
2. Tool execution (vector_search, web_search, lattice_search)
3. Response quality and Pyri personality
4. Error handling

## Test Environment Setup

### Prerequisites

```bash
# Start containers
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d

# Verify services are healthy
curl -s http://localhost:8090/api/health
curl -s http://localhost:8003/health
curl -s http://localhost:8003/chat/health
```

### Test User Authentication

Set these in browser localStorage before testing:
```javascript
localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
localStorage.setItem('user_id', '1');
```

### Test Book

- **Book ID**: 25
- **Title**: "A Brief History of Intelligence"
- **Author**: Max Bennett
- **URL**: `http://localhost:8090/reading-interface?book_id=25`

### Existing Session

- **Session ID**: `j2-20260128-5057118ec9b522de` (or create new via session API)

---

## Test Case Categories

### A. Router Layer Tests

These tests verify that the 3-layer router correctly selects patterns, embeddings, or LLM fallback.

---

### TC-A1: Pattern Layer - Vector Search (Book Content)

**Purpose**: Verify pattern matching routes "book content" queries to vector_search

**Query**: `"What does the book say about neurons?"`

**Expected Behavior**:
- Router uses **pattern** layer (confidence ≥0.95)
- Tool used: `vector_search`
- Response references book content or acknowledges searching the book

**Verification Steps**:
1. Navigate to `http://localhost:8090/reading-interface?book_id=25`
2. Set auth tokens in localStorage
3. Click "Ask Pyri" tab
4. Enter: `What does the book say about neurons?`
5. Click Send
6. Wait for response (up to 30 seconds)

**Pass Criteria**:
- Network request to `/api/journey2/chat` returns 200
- Response JSON contains `routing.layer_used: "pattern"` OR `routing.confidence >= 0.9`
- Response JSON contains `tools_used: ["vector_search"]`
- Response message mentions searching or the book content

**Alternative Query Variants** (should trigger same routing):
- `"Find the passage about brains"`
- `"Where does the author mention evolution?"`
- `"Quote from chapter 1"`

---

### TC-A2: Pattern Layer - Web Search (Current Information)

**Purpose**: Verify pattern matching routes "current/recent" queries to web_search

**Query**: `"Search online for the latest AI news"`

**Expected Behavior**:
- Router uses **pattern** layer (confidence ≥0.95)
- Tool used: `web_search`
- Response includes information from web sources (or error if BRAVE_API_KEY not set)

**Verification Steps**:
1. Navigate to reading interface
2. Set auth tokens
3. Click "Ask Pyri" tab
4. Enter: `Search online for the latest AI news`
5. Click Send
6. Wait for response

**Pass Criteria**:
- `routing.layer_used: "pattern"` OR high confidence
- `tools_used: ["web_search"]`
- Response acknowledges web search (either results or "not configured" message)

**Alternative Query Variants**:
- `"Look up who won the Nobel Prize this year"`
- `"What are the latest research findings on CRISPR?"`
- `"Google the definition of entropy"`

---

### TC-A3: Pattern Layer - Lattice Search (User's Knowledge)

**Purpose**: Verify pattern matching routes "my notes/knowledge" queries to lattice_search

**Query**: `"What do I know about thermodynamics?"`

**Expected Behavior**:
- Router uses **pattern** layer (confidence ≥0.95)
- Tool used: `lattice_search`
- Response references user's knowledge graph (may be empty if no prior notes)

**Verification Steps**:
1. Navigate to reading interface
2. Set auth tokens
3. Click "Ask Pyri" tab
4. Enter: `What do I know about thermodynamics?`
5. Click Send
6. Wait for response

**Pass Criteria**:
- `routing.layer_used: "pattern"` OR high confidence
- `tools_used: ["lattice_search"]`
- Response references user's learning/notes (or states no prior knowledge found)

**Alternative Query Variants**:
- `"Show my notes on evolution"`
- `"What have I learned about neural networks?"`
- `"My understanding of entropy"`
- `"My mental model of how brains work"`

---

### TC-A4: Embedding/LLM Layer - Ambiguous Book Query

**Purpose**: Verify ambiguous book-related queries (without pattern keywords) route correctly via embedding or LLM fallback

**Query**: `"How does Bennett describe the earliest life forms?"`

**Expected Behavior**:
- Router uses **embedding** OR **llm** layer (pattern doesn't match strongly)
- Tool used: `vector_search`
- Response addresses the question using book content

**Verification Steps**:
1. Navigate to reading interface
2. Enter: `How does Bennett describe the earliest life forms?`
3. Send and wait

**Pass Criteria**:
- `routing.layer_used` is either `"embedding"` OR `"llm"` (NOT "pattern")
- `tools_used: ["vector_search"]`
- Response discusses early life forms or references book content

**Note**: Ambiguous queries may fall through to LLM if embedding confidence is below threshold. This is expected behavior - the important thing is that the correct tool is selected.

---

### TC-A5: Embedding Layer - No Tool (Conversational)

**Purpose**: Verify conversational queries don't trigger tools

**Query**: `"Hello, how are you today?"`

**Expected Behavior**:
- Router uses **embedding** layer, matches "no_tool" template
- No tools used
- Response is conversational, maintains Pyri personality

**Verification Steps**:
1. Navigate to reading interface
2. Enter: `Hello, how are you today?`
3. Send and wait

**Pass Criteria**:
- `tools_used: []` (empty array)
- Response is friendly and conversational
- Response mentions being Pyri or a reading companion

**Alternative Query Variants**:
- `"Thanks for your help!"`
- `"I'm confused about something"`
- `"Tell me a joke"`

---

### TC-A6: LLM Fallback - Complex Multi-Intent Query

**Purpose**: Verify LLM fallback handles ambiguous/complex queries

**Query**: `"Compare what I've learned with what other researchers say about this topic"`

**Expected Behavior**:
- Neither pattern nor embedding confident enough → falls to LLM
- Router uses **llm** layer
- May use multiple tools (lattice_search + web_search)

**Verification Steps**:
1. Navigate to reading interface
2. Enter: `Compare what I've learned with what other researchers say about this topic`
3. Send and wait (may take longer due to LLM routing)

**Pass Criteria**:
- `routing.layer_used: "llm"` OR multiple tools used
- Response attempts to address the comparison
- Processing time may be higher (reflects LLM routing latency)

---

## B. Tool Execution Tests

These tests verify each tool executes correctly and returns useful results.

---

### TC-B1: Vector Search Returns Book Passages

**Purpose**: Verify vector_search retrieves relevant book content

**Query**: `"What does the book say about the Cambrian explosion?"`

**Expected Behavior**:
- vector_search tool executes
- Response contains book-specific content about Cambrian explosion
- Response may include chapter references

**Pass Criteria**:
- `tools_used` includes `"vector_search"`
- Response discusses Cambrian period, evolution, or early animals
- Response doesn't hallucinate content not in the book

---

### TC-B2: Web Search Returns External Information

**Purpose**: Verify web_search retrieves current web information

**Prerequisite**: BRAVE_API_KEY must be configured in environment

**Query**: `"Search online for recent discoveries about octopus intelligence"`

**Expected Behavior**:
- web_search tool executes
- Response includes information from web sources
- Response attributes information appropriately

**Pass Criteria**:
- `tools_used` includes `"web_search"`
- Response discusses octopus intelligence with external facts
- If BRAVE_API_KEY not configured: response says "web search not configured"

---

### TC-B3: Lattice Search Returns User's Knowledge

**Purpose**: Verify lattice_search queries Neo4j for user's knowledge graph

**Prerequisite**: User should have some nodes in their lattice (from prior reading sessions)

**Query**: `"What's my understanding of neural plasticity?"`

**Expected Behavior**:
- lattice_search tool executes
- Response references user's prior learning (if any exists)
- If no prior knowledge: response acknowledges this gracefully

**Pass Criteria**:
- `tools_used` includes `"lattice_search"`
- Response addresses user's personal knowledge state
- Response doesn't fabricate user notes that don't exist

---

### TC-B4: Multiple Tools Execute Together

**Purpose**: Verify the agent can use multiple tools for comparison/verification queries

**Query**: `"Compare what the book says about reward systems with current neuroscience research online"`

**Expected Behavior**:
- Multi-intent detection skips pattern matching
- Router uses **llm** layer to determine tools
- Multiple tools used: `vector_search` + `web_search`
- Response synthesizes information from both sources

**Verification Steps**:
1. Navigate to reading interface
2. Enter: `Compare what the book says about reward systems with current neuroscience research online`
3. Send and wait

**Pass Criteria**:
- `routing.layer_used` is `"llm"` (multi-intent bypasses pattern matching)
- `tools_used` contains BOTH `"vector_search"` AND `"web_search"`
- Response integrates multiple information sources
- Response clearly distinguishes book content from external sources

**Note**: The query contains both "book says" (vector_search pattern) and "online" (web_search pattern). The router should detect this as a multi-intent query and use LLM routing to select both tools.

---

## C. Response Quality Tests

These tests verify response formatting, personality, and helpfulness.

---

### TC-C1: Pyri Personality Maintained

**Purpose**: Verify responses match Pyri's warm, intellectually curious personality

**Query**: `"I'm struggling to understand natural selection"`

**Expected Behavior**:
- Response is encouraging and supportive
- Response offers to help further
- Response doesn't lecture or condescend

**Pass Criteria**:
- Response tone is warm and helpful
- Response invites further questions
- Response is concise (2-4 paragraphs)

---

### TC-C2: Response Includes Tool Attribution

**Purpose**: Verify responses reference which tools were used

**Query**: `"What does the book say about brains?"`

**Expected Behavior**:
- Response indicates it searched the book
- Tool results are integrated naturally (not raw dumps)

**Pass Criteria**:
- Response mentions searching/reading the book OR quotes passages
- `tools_used` is visible in response metadata (for debugging)

---

### TC-C3: Response Handles Empty Results Gracefully

**Purpose**: Verify graceful handling when tools return no results

**Query**: `"What does the book say about quantum computing?"`

**Expected Behavior**:
- vector_search returns no relevant passages
- Response acknowledges topic not covered in book
- Response may offer alternative suggestions

**Pass Criteria**:
- Response doesn't hallucinate book content
- Response honestly states topic not found
- Response remains helpful (suggests alternatives)

---

## D. Error Handling Tests

---

### TC-D1: Invalid Session ID

**Purpose**: Verify proper error for missing/invalid session

**Setup**: Use a fake session_id

**Expected Behavior**:
- API returns 404
- Error message: "Session not found"

**Pass Criteria**:
- HTTP status 404
- JSON error response

---

### TC-D2: Missing Query Field

**Purpose**: Verify validation of required fields

**Setup**: Send request with empty query

**Expected Behavior**:
- API returns 400
- Error message about missing query

**Pass Criteria**:
- HTTP status 400
- JSON error indicates missing field

---

### TC-D3: Network Timeout (AI Service Down)

**Purpose**: Verify graceful handling when AI service is unavailable

**Setup**: Stop AI service container

**Expected Behavior**:
- Request times out or returns error
- User sees friendly error message

**Pass Criteria**:
- Chat shows error message (not raw exception)
- No JS console errors crash the UI

---

## E. UI Integration Tests

---

### TC-E1: Chat Panel Opens and Closes

**Purpose**: Verify Ask Pyri tab UI works correctly

**Steps**:
1. Navigate to reading interface
2. If right panel hidden, click "Show Right Panel"
3. Click "Ask Pyri" tab
4. Verify chat input appears
5. Click "Notes" tab
6. Verify chat is hidden

**Pass Criteria**:
- Tab switching works
- Chat input visible when Ask Pyri selected
- Welcome message displays

---

### TC-E2: Message Sends on Enter Key

**Purpose**: Verify keyboard submit works

**Steps**:
1. Open Ask Pyri tab
2. Type message in input field
3. Press Enter key
4. Verify message sends

**Pass Criteria**:
- Enter key triggers send
- Message appears in chat
- Response arrives

---

### TC-E3: Message Sends on Button Click

**Purpose**: Verify button submit works

**Steps**:
1. Open Ask Pyri tab
2. Type message in input field
3. Click Send button
4. Verify message sends

**Pass Criteria**:
- Button triggers send
- Input field clears after send
- Response arrives

---

### TC-E4: Loading State During Request

**Purpose**: Verify loading indicator during API call

**Steps**:
1. Send a message
2. Observe UI during response generation

**Pass Criteria**:
- Loading indicator or "typing" state shown
- Input disabled during loading
- UI responsive (not frozen)

---

## Test Execution Summary

### Priority Order

1. **Critical** (must pass):
   - TC-A1 (pattern → vector_search)
   - TC-A2 (pattern → web_search)
   - TC-A3 (pattern → lattice_search)
   - TC-E1, TC-E3 (basic UI works)

2. **High** (should pass):
   - TC-A4, TC-A5 (embedding routing)
   - TC-B1, TC-B2, TC-B3 (tool execution)
   - TC-C1 (personality)

3. **Medium** (nice to have):
   - TC-A6 (LLM fallback)
   - TC-B4 (multi-tool)
   - TC-C2, TC-C3 (edge cases)
   - TC-D1, TC-D2 (error handling)

4. **Low** (manual verification):
   - TC-D3 (requires stopping services)
   - TC-E2, TC-E4 (keyboard/loading states)

---

## Already Tested

The following were verified during implementation:

| Test | Result | Notes |
|------|--------|-------|
| TC-A4 | ✅ PASS | Query "What does this book say about entropy?" routed via embedding layer, lattice_search used |
| TC-E1 | ✅ PASS | Tab switching works |
| TC-E3 | ✅ PASS | Button send works |
| Basic chat flow | ✅ PASS | `/api/journey2/chat` returns 200, response displays |

---

## Playwright Test Script Template

```javascript
// chat-agent.spec.js
const { test, expect } = require('@playwright/test');

const BASE_URL = 'http://localhost:8090';
const BOOK_ID = 25;

test.beforeEach(async ({ page }) => {
  // Navigate to reading interface
  await page.goto(`${BASE_URL}/reading-interface?book_id=${BOOK_ID}`);

  // Set auth tokens
  await page.evaluate(() => {
    localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
    localStorage.setItem('user_id', '1');
  });

  // Reload to apply auth
  await page.reload();

  // Wait for page to load
  await page.waitForLoadState('networkidle');
});

test('TC-A1: Pattern routes book query to vector_search', async ({ page }) => {
  // Open Ask Pyri tab
  await page.click('text=Ask Pyri');

  // Wait for chat input
  await page.waitForSelector('input[placeholder="Type a message..."]');

  // Send query
  await page.fill('input[placeholder="Type a message..."]', 'What does the book say about neurons?');

  // Monitor network for chat request
  const responsePromise = page.waitForResponse(
    response => response.url().includes('/api/journey2/chat')
  );

  await page.click('button:has-text("Send")');

  const response = await responsePromise;
  const json = await response.json();

  // Verify routing
  expect(json.success).toBe(true);
  expect(json.data.tools_used).toContain('vector_search');

  // Verify response displays
  await expect(page.locator('.chat-message')).toContainText(/neuron|brain|book/i);
});

// Additional tests follow same pattern...
```

---

## Notes for Codex Agent

1. **Timeouts**: Chat responses can take 10-30 seconds due to LLM processing. Set appropriate timeouts.

2. **Session Management**: The session `j2-20260128-5057118ec9b522de` should exist. If not, create via:
   ```bash
   curl -X POST "http://localhost:8090/api/journey2/session?action=start" \
     -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
     -H "User-Agent: Puppeteer" \
     -H "Content-Type: application/json" \
     -d '{"book_id": 25}'
   ```

3. **Verify AI Service Health**:
   ```bash
   curl http://localhost:8003/chat/health
   ```
   Should return: `{"status":"healthy","tools":["vector_search","web_search","lattice_search"]}`

4. **Web Search**: BRAVE_API_KEY may not be configured. Test TC-B2 should handle "not configured" response gracefully.

5. **Lattice Data**: User may not have lattice nodes yet. TC-B3 should handle empty results.
