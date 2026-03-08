# Backend Observer Protocol for Dr. Wolf UX Testing

**Date:** January 31, 2026
**Role:** Backend Observer (Agent 2 in Double-Agent Architecture)
**Constraint:** Code-only. Never touches the browser. Monitors systems while Dr. Wolf tests.
**Companion Document:** `wolf-ux-testing-plan.md` (Dr. Wolf's browser-only UX tests)

---

## Pre-Condition: What Is book_id=25?

**Book:** "A Brief History of Intelligence" by Max Bennett
**Format:** EPUB, public domain access
**Significance for Wolf:** This is a neuroscience book about the evolution of brains and intelligence. Wolf, as a cognitive scientist who studies the reading brain, will find this thematically adjacent to her own work. She will have opinions about Bennett's claims. This is a strong book choice -- it signals that Pyri was built by someone who takes the subject matter seriously. Wolf will likely engage deeply with the content rather than dismissing it.

---

## System Architecture Quick Reference

```
Browser (Wolf)
    |
    v
PHP Web App (pyri_web_2026_claude:8090)
    |
    +---> MySQL (pyri_mysql_2026_claude:3309) -- sessions, notes, highlights, books
    |
    +---> PostgreSQL (pyri_postgres_2026_claude:5433) -- book_chunks for vector search, chat_transcripts
    |
    +---> AI Service (pyri_ai_2026_claude:8003) -- chat, bayesian updates, lattice
              |
              +---> Neo4j (persona-neo4j:7475/7688) -- lattice graph, shadow graph
              +---> Anthropic API -- LLM calls for chat + bayesian updates
              +---> Redis (pyri_redis_2026_claude:6381) -- caching
```

---

## Phase 0: Pre-Test Backend Setup

Run these commands BEFORE Wolf's browser session begins. Each command validates a system component.

### 0.1 Verify All Services Are Running

```bash
# Check all containers are up
docker ps --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}" | grep -E "pyri_|persona-neo4j"

# Expected: All containers show "Up" status
# PREEMPTIVE FLAG: If any container is not running, Wolf will hit errors immediately
```

### 0.2 Health Checks

```bash
# PHP Web App
curl -s http://localhost:8090/api/environment-config | jq '.success'
# Expected: true

# AI Service
curl -s http://localhost:8003/health | jq '.status'
# Expected: "healthy"

# Lattice Service (Neo4j)
curl -s http://localhost:8003/lattice/health | jq '{status, neo4j_connected}'
# Expected: {"status":"healthy","neo4j_connected":true}

# Chat Agent
curl -s http://localhost:8003/chat/health | jq '.status'
# Expected: "healthy"
```

### 0.3 Verify book_id=25 Exists and Has Content

```bash
# Check book record
curl -s "http://localhost:8090/api/reading-interface---?action=get_book_info&book_id=25" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | jq '{title: .title, author: .author, format: .format, total_pages: .total_pages}'
# Expected: "A Brief History of Intelligence", Max Bennett

# Check chapter content exists
curl -s "http://localhost:8090/api/reading-interface---?action=get_table_of_contents&book_id=25" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer" | jq '.chapters | length'
# Expected: > 0 (book has chapters loaded)

# PREEMPTIVE FLAG: If 0 chapters, Wolf will see a blank reading interface
```

### 0.4 Check Existing User State

```bash
# Check if user 1 has existing lattice nodes (from prior sessions)
curl -s "http://localhost:8003/lattice/users/1/lattice" | jq '.total_count'
# Note the count -- Wolf's visualization will show these existing nodes

# Check if there's an existing Journey 2 session
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT id, status, preread_phase, created_at FROM journey2_sessions WHERE user_id=1 AND book_id=25 ORDER BY created_at DESC LIMIT 3;"
# Note: If an active/ready session exists, the frontend may resume it rather than creating new
```

### 0.5 Start Log Tailing

Open these in separate terminal sessions (or use tmux/screen):

```bash
# Terminal 1: PHP API access log (all API calls Wolf triggers)
docker exec pyri_web_2026_claude tail -f /var/www/html/log/api-access.log

# Terminal 2: PHP API error log (any PHP errors)
docker exec pyri_web_2026_claude tail -f /var/www/html/log/api-error.log

# Terminal 3: AI Service logs (LLM calls, bayesian updates, chat)
docker logs -f pyri_ai_2026_claude 2>&1

# Terminal 4: Neo4j logs (graph operations)
docker logs -f persona-neo4j 2>&1 | grep -i "error\|warn\|exception"
```

---

## Phase 1: First Contact -- Backend Observations

Wolf navigates to `http://localhost:8090/reading-interface?book_id=25`.

### What Fires on Page Load

The reading interface triggers this API call sequence on load:

| Order | API Call | Method | Purpose |
|-------|----------|--------|---------|
| 1 | `/api/reading-interface---?action=get_book_info&book_id=25` | GET | Fetch book metadata + reading progress |
| 2 | `/api/reading-interface---?action=get_table_of_contents&book_id=25` | GET | Fetch chapter list for sidebar |
| 3 | `/api/reading-interface---?action=get_chapter_content&book_id=25&chapter=1` | GET | Fetch first chapter HTML content |
| 4 | `/api/reading-interface---?action=get_notes&book_id=25` | GET | Fetch existing highlights/notes |
| 5 | `/api/journey2/session?action=start` | POST | Start or resume Journey 2 session |
| 6 | `/api/journey2/session?action=prepare` | POST | Trigger Adlerian pre-read (if new session) |
| 7 | `/api/journey2/session?action=status&session_id=xxx` | GET | Poll session readiness |

### Observer Commands for Phase 1

```bash
# Monitor: Watch API calls as Wolf loads the page
# (Already running in Terminal 1 via api-access.log tail)

# After page loads, verify session was created:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT id, status, preread_phase, book_id, created_at
   FROM journey2_sessions
   WHERE user_id=1 ORDER BY created_at DESC LIMIT 1;"

# Check if pre-read is running (can take 5-18 minutes for Adlerian mode):
# Look for these in AI service logs:
# "[InspectionalRead]" messages = Phase 1 running
# "[AnalyticalRead]" messages = Phase 2 running
# "Section X of Y" = progress indicator
```

### Wolf Test Mapping: Phase 1

| Wolf Test | Backend Observable | What to Watch |
|-----------|-------------------|---------------|
| 1.1 Page Load | `get_book_info` returns 200 within 500ms | If slow: check MySQL connection, book table |
| 1.2 First Impression | `get_chapter_content` returns HTML with actual book text | If empty: chapter parsing failed during import |
| 1.3 Visual Accessibility | No backend observable (pure CSS/frontend) | N/A |
| 1.4 Orientation | No backend observable | N/A |
| 1.5 Book Identification | `get_book_info` response contains title/author | Verify title="A Brief History of Intelligence", author="Max Bennett" |
| 1.6 Pyri's Presence | `session?action=start` succeeds | If 401: auth token not set. If session fails: DB schema issue |
| 1.7 What Do I Do First | No backend observable | N/A |

### Common Phase 1 Failure Modes

| Failure | Backend Symptom | Log Pattern |
|---------|----------------|-------------|
| Blank page | `get_book_info` returns 404 or access denied | `flog: Book access failed for user 1, book 25` |
| No chapter text | `get_chapter_content` returns empty HTML | Check `book_content` table: `SELECT COUNT(*) FROM book_content WHERE book_id=25` |
| Auth failure | 401 on any API call | `JWTAuth` error in api-error.log |
| Session won't start | `session?action=start` returns 400/500 | `Journey2 Session API error:` in api-error.log |
| Pre-read stuck | Session status stays "preparing" | AI service log shows timeout or Anthropic API error |

---

## Phase 2: Reading -- Backend Observations

Wolf reads, highlights, chats with Pyri.

### 2.1-2.3 Reading Comfort / Scroll / Uninterrupted Flow

**Backend:** Mostly quiet during passive reading. Occasional calls:

```bash
# Watch for scroll position saves:
# POST /api/reading-interface---?action=update_reading_position
# These fire periodically as Wolf scrolls -- fire-and-forget
```

**PREEMPTIVE CHECK:** If the pre-read is still running (Adlerian mode takes up to 18 minutes), the session may not be in "active" status yet. Chat and highlights may behave differently before the session is ready.

```bash
# Check if session is ready for interaction:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT id, status, preread_phase FROM journey2_sessions
   WHERE user_id=1 AND book_id=25 AND status IN ('active','ready')
   ORDER BY created_at DESC LIMIT 1;"
```

### 2.4-2.5 Highlighting -- The Lattice Update Pipeline

When Wolf highlights text, this sequence fires:

```
Browser: User selects text, saves highlight
    |
    v
POST /api/reading-interface---?action=save_note  (saves highlight to MySQL)
    |
    v
POST /api/journey2/highlight-trigger  (fire-and-forget, async)
    |
    v
PHP highlight-trigger.php:
    +---> DSPyClient::bayesianUpdate()
    |        |
    |        v
    |     POST http://pyri_ai:8003/dspy/bayesian-update
    |        |
    |        v
    |     BayesianUpdateService.process_trigger():
    |        Step 1: Vector search for relevant prior nodes
    |        Step 2: LLM judges update (Anthropic API call)
    |        Step 3: Apply changes to graph (Neo4j write)
    |
    +---> BehavioralSignalService::logTrigger()  (writes to journey2_behavioral_signals table)
```

**Request to AI service (`/dspy/bayesian-update`):**
```json
{
  "user_id": "1",
  "session_id": "<session_id>",
  "trigger": {
    "type": "highlight",
    "content": "<highlighted text>",
    "chapter_context": "<500 chars before/after highlight>",
    "location": {"chapter_id": 1, "character_start": 100, "character_end": 200}
  },
  "current_lattice": [],
  "shadow_nodes": []
}
```

**Response from AI service:**
```json
{
  "success": true,
  "event_id": "<uuid>",
  "applied_changes": [
    {"type": "node_created", "node_id": "<uuid>", "name": "concept_name"}
  ],
  "shadow_updates": [],
  "pipeline_result": {"nodes": 2, "edges": 1, "timings": {...}}
}
```

**Observer commands during highlighting:**

```bash
# Watch for highlight trigger calls in API log:
# Look for: POST /api/journey2/highlight-trigger

# Watch AI service for Bayesian update processing:
# Look for: "[BayesianUpdateService]" or "unified_graph_update" in AI logs

# After a highlight, verify lattice was updated:
curl -s "http://localhost:8003/lattice/users/1/lattice" | jq '.total_count'
# Count should increase after each highlight

# Check behavioral signal was logged:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT event_type, trigger_type, LEFT(content, 80) as content_preview, created_at
   FROM journey2_behavioral_signals
   WHERE user_id=1 ORDER BY created_at DESC LIMIT 5;"
```

**Expected latency for highlight processing:**
- `save_note` (MySQL write): < 100ms
- `highlight-trigger` (fire-and-forget): Wolf does NOT wait for this
- AI Bayesian update behind the scenes: 2-8 seconds (LLM call + Neo4j write)

**IMPORTANT:** The highlight-trigger endpoint is fire-and-forget. It returns success immediately even if the Bayesian update fails. Wolf will never see an error from a failed lattice update -- she will only notice later if the visualization is missing nodes.

### 2.6-2.8 Chat -- The Chat Agent Pipeline

When Wolf sends a chat message, this sequence fires:

```
Browser: User types message and hits send
    |
    v
POST /api/journey2/chat
    |
    v
PHP chat.php:
    +---> SessionService::getSessionStatus()  (verify session exists)
    +---> Fetch book metadata from MySQL (title, author, chapter)
    +---> Fetch user_sketch (if exists)
    +---> Fetch objectives (if exists)
    +---> DSPyClient::chat()
    |        |
    |        v
    |     POST http://pyri_ai:8003/chat
    |        |
    |        v
    |     ChatAgent.chat():
    |        1. 3-layer router determines tools needed
    |        2. Execute tools in parallel (vector_search, web_search, lattice_search)
    |        3. Synthesize response via LLM
    |
    +---> BehavioralSignalService::logTrigger() (logs as 'question' type)
    +---> PostHogService::capture('chat_message', ...) (analytics)
```

**Request to AI service (`/chat`):**
```json
{
  "query": "What is this chapter arguing?",
  "user_id": "1",
  "session_id": "<session_id>",
  "book_id": 25,
  "book_title": "A Brief History of Intelligence",
  "book_author": "Max Bennett",
  "chapter_number": 1,
  "chapter_title": "<chapter title>",
  "user_sketch": null,
  "objectives": [],
  "conversation_history": []
}
```

**Response from AI service:**
```json
{
  "message": "<Pyri's response text>",
  "tools_used": ["vector_search", "lattice_search"],
  "tool_results": {"vector_search": "...", "lattice_search": "..."},
  "routing": {
    "tools": ["vector_search"],
    "confidence": 0.85,
    "reasoning": "User asks about chapter content",
    "layer_used": "layer_1",
    "latency_ms": 150
  },
  "model_used": "claude-sonnet-4-20250514",
  "processing_time_ms": 3500
}
```

**Observer commands during chat:**

```bash
# Watch for chat API calls:
# In api-access.log: POST /api/journey2/chat

# In AI service logs, watch for:
# "ChatAgent" - routing decisions
# "tools_used" - which tools were invoked
# "processing_time_ms" - total latency

# After chat, check the response was logged:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT event_type, trigger_type, LEFT(content, 100), created_at
   FROM journey2_behavioral_signals
   WHERE user_id=1 AND trigger_type='question'
   ORDER BY created_at DESC LIMIT 3;"
```

**Expected latency for chat:**
- PHP preprocessing (session lookup, book fetch): 50-200ms
- AI service routing: 100-300ms
- Tool execution (vector search, etc.): 200-1000ms
- LLM synthesis (Anthropic API): 2000-8000ms
- **Total expected: 3-10 seconds**

**Wolf's tolerance:** Under 5 seconds feels responsive. 5-10 seconds is noticeable. Over 10 seconds feels broken to a non-tech user.

**Common chat failure modes:**

| Failure | Backend Symptom | Impact on Wolf |
|---------|----------------|----------------|
| No session found | 404 from `/api/journey2/chat` | "Something went wrong" error |
| Anthropic API timeout | 503 from AI service | Long wait, then error message |
| Anthropic rate limit | 429 from AI service | Same as timeout from Wolf's perspective |
| Empty vector index | Tools return no results | Generic response, not book-specific |
| No book chunks indexed | Vector search returns 0 results | Pyri can't reference specific passages |

### 2.9 Notes

```bash
# Watch for note saves:
# POST /api/reading-interface---?action=save_note
# POST /api/reading-interface---?action=update_note

# Verify notes are persisted:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT id, LEFT(selected_text, 60) as highlight, LEFT(note_text, 60) as note, created_at
   FROM user_book_notes
   WHERE user_id=1 AND book_id=25
   ORDER BY created_at DESC LIMIT 5;"
```

### Wolf Test Mapping: Phase 2

| Wolf Test | Backend Observable | What to Watch |
|-----------|-------------------|---------------|
| 2.1 Reading Comfort | No backend call during passive reading | N/A |
| 2.2 Scroll/Navigation | `update_reading_position` fires periodically | If missing: position won't persist on reload |
| 2.3 Uninterrupted Flow | No unsolicited API calls from backend | If AI service logs show unprompted calls: bug |
| 2.4 Highlighting | `save_note` returns 200 | If 500: MySQL write failed |
| 2.5 After Highlighting | `highlight-trigger` fires, AI service processes | Check lattice node count increases |
| 2.6 Attempting Chat | `POST /api/journey2/chat` receives request | If 404/401: session or auth issue |
| 2.7 Chat Quality | AI service `/chat` response time + tools_used | If no tools used: router may have failed |
| 2.8 Deeper Question | Same as 2.7, check conversation_history is passed | If history missing: context is lost between turns |
| 2.9 Notes | `save_note` + `update_note` succeed | Check MySQL for persisted notes |
| 2.10 Distraction | No backend interruptions | Verify no unsolicited API calls |

---

## Phase 3: Visualization -- Backend Observations

Wolf looks for the mental model visualization (Knowledge Graph).

### Data Source for the Visualization

The Knowledge Graph UI calls:

```
GET /api/knowledge-graph---query?action=get_user_graph
    |
    v
PHP knowledge-graph---query.php:
    +---> LatticeClient::getUserLatticeGraph(userId)
    |        |
    |        v
    |     GET http://pyri_ai:8003/lattice/users/1/lattice/graph
    |        Returns: {nodes, edges, topics}
    |
    +---> LatticeClient::getShadowGraph(userId, sessionId, 'active')
    |        |
    |        v
    |     GET http://pyri_ai:8003/lattice/users/1/shadow-graph?session_id=xxx&status=active
    |        Returns: {targets} (shown as [Target] nodes in UI)
    |
    +---> MySQL: Fetch sources (books read by user)
```

**Observer commands for Phase 3:**

```bash
# Before Wolf navigates to the graph, check what data exists:

# Lattice nodes (user's mental model):
curl -s "http://localhost:8003/lattice/users/1/lattice/graph" | jq '{
  node_count: (.nodes | length),
  edge_count: (.edges | length),
  topic_count: (.topics | length),
  sample_nodes: [.nodes[:3][] | {name: .display_name, type: .node_type, confidence: .confidence}]
}'

# Shadow graph (Pyri's predictions):
# First get the active session ID:
SESSION_ID=$(mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -sN -e \
  "SELECT id FROM journey2_sessions WHERE user_id=1 AND book_id=25 AND status IN ('active','ready','completed') ORDER BY created_at DESC LIMIT 1;")
echo "Session: $SESSION_ID"

# Then query shadow graph:
curl -s "http://localhost:8003/lattice/users/1/shadow-graph?session_id=$SESSION_ID&status=active" | jq '.total_count'

# Watch for the knowledge graph API call:
# In api-access.log: GET /api/knowledge-graph---query?action=get_user_graph
```

**PREEMPTIVE FLAG:** If the lattice has 0 nodes AND the pre-read hasn't completed, the visualization will be empty. Wolf will see a blank graph and think "Where are my mental models?"

### Wolf Test Mapping: Phase 3

| Wolf Test | Backend Observable | What to Watch |
|-----------|-------------------|---------------|
| 3.1 Finding Visualization | No backend call until she navigates | N/A (pure frontend navigation) |
| 3.2 First Impression | `get_user_graph` returns nodes | If 0 nodes: pre-read may not have completed |
| 3.3 Terminology Audit | Node names come from `display_name` field in Neo4j | Check: are names human-readable or canonical_name slugs? |
| 3.4 Single Node Click | Frontend reads from already-fetched data | Node properties (sensitivity, bandwidth, etc.) are in the response |
| 3.5 Connections | `edges` array in lattice/graph response | If 0 edges: relationships weren't created during pre-read |
| 3.6 Getting Back | No backend call | N/A |

**AUTH DIVERGENCE:** Knowledge Graph API (`knowledge-graph---query.php`) uses `JWTAuth::requireAuth()` while Journey 2 APIs (session.php, chat.php, highlight-trigger.php) use `AuthMiddleware::getCurrentUserId()`. If the test token validates differently between these two middlewares, Wolf could successfully use chat/highlights but fail when viewing the Knowledge Graph.

---

## Phase 4: Edge Cases -- Backend Observations

### 4.1 Clicking Unexpected Areas
No backend impact unless Wolf accidentally triggers an API call.

### 4.2 Gibberish in Chat

```bash
# Watch: POST /api/journey2/chat with query="hmm" or query="?"
# The chat agent should handle gracefully -- check AI service logs for:
# - Routing decision (may route to "no tools needed")
# - Response generation time (should be faster for simple queries)
# - No 500 errors
```

### 4.3 Rapid Highlights

**This is the most interesting edge case for the backend.**

```bash
# When Wolf highlights several passages within 10 seconds:
# Each highlight fires TWO calls:
#   1. POST /api/reading-interface---?action=save_note (synchronous, queued)
#   2. POST /api/journey2/highlight-trigger (fire-and-forget, parallel)

# The highlight-trigger calls ALL hit the AI service simultaneously:
# - Multiple concurrent /dspy/bayesian-update calls
# - Each one does: vector search + LLM call + Neo4j write
# - Risk: Neo4j write conflicts, LLM rate limits

# Monitor for errors:
# In AI service logs, look for:
#   "[BayesianUpdateService] Process trigger error:"
#   "rate_limit" or "429" from Anthropic
#   Neo4j transaction deadlocks

# After rapid highlights, verify all were saved:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT COUNT(*) as total_highlights
   FROM user_book_notes
   WHERE user_id=1 AND book_id=25 AND note_type='highlight';"

# And check lattice updates:
curl -s "http://localhost:8003/lattice/users/1/lattice" | jq '.total_count'
# May be fewer than expected if some Bayesian updates failed silently
```

**CRITICAL NOTE:** The highlight-trigger endpoint returns success even on failure (fire-and-forget pattern). Wolf will never see an error, but lattice nodes may be missing.

### 4.4 Very Long Chat Message

```bash
# Watch: The long academic message (~400 chars) will be sent to the AI service
# Monitor processing time -- longer queries take more tokens and more time
# Check AI service logs for:
#   - Token counts (input_tokens, output_tokens)
#   - Total processing_time_ms (may exceed 10 seconds for complex query)
#   - tools_used (should include vector_search for book-specific answer)
```

### 4.5 Waiting for Response

```bash
# The loading/typing indicator is purely frontend
# Backend: monitor the actual response time:
# In AI service logs: look for "processing_time_ms" in the chat response

# If > 10 seconds, Wolf will think it's frozen
# Common causes of slow responses:
#   - Anthropic API latency spikes
#   - Vector search timeout
#   - Large conversation_history payload
```

### 4.6 Session Persistence (Close and Return)

```bash
# BEFORE Wolf closes the tab, capture current state:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT COUNT(*) as highlights FROM user_book_notes WHERE user_id=1 AND book_id=25;"
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT id, status FROM journey2_sessions WHERE user_id=1 AND book_id=25 ORDER BY created_at DESC LIMIT 1;"

# AFTER Wolf closes and reopens:
# Watch for: the same API call sequence as Phase 1
# Key question: Does session?action=start RESUME the existing session or create a new one?

# Check: Was reading position saved?
# NOTE: The user_reading_progress table name and columns have not been verified against migrations.
# If this query fails, check SHOW TABLES LIKE '%progress%' or SHOW TABLES LIKE '%reading%' in the pyri database to find the actual table name.
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT reading_position, last_position_update
   FROM user_reading_progress
   WHERE user_id=1 AND book_id=25;"

# Check: Are highlights still in DB?
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT COUNT(*) as highlights FROM user_book_notes WHERE user_id=1 AND book_id=25;"
# Should be same count as before close

# PREEMPTIVE FLAG: Chat history is NOT persisted server-side between page loads.
# Wolf will lose her conversation history when she closes and reopens.
# Highlights and notes ARE persisted (MySQL).
# Reading position depends on whether update_reading_position fired before close.
```

### 4.7 Network/Loading Failure

```bash
# To simulate, you could temporarily stop the AI service:
# docker stop pyri_ai_2026_claude
# (DO NOT actually do this during Wolf's test -- note for future testing)

# What happens when AI is down:
# - Chat: PHP gets curl timeout -> returns 502/503 -> frontend shows error
# - Highlight trigger: PHP catches exception, returns success anyway (fire-and-forget)
# - Knowledge graph: PHP catches exception, returns empty graph
# - Session start: PHP gets connection error -> returns 500

# Monitor for error patterns:
# In api-error.log: "Lattice service connection failed" or "DSPy service connection failed"
```

### Wolf Test Mapping: Phase 4

| Wolf Test | Backend Observable | What to Watch |
|-----------|-------------------|---------------|
| 4.1 Unexpected Click | Usually no backend call | Watch for accidental API calls |
| 4.2 Gibberish Chat | Chat endpoint processes normally | Check response doesn't error |
| 4.3 Rapid Highlights | Multiple concurrent bayesian-update calls | Watch for Neo4j conflicts, rate limits |
| 4.4 Long Message | Chat with large token count | Monitor processing_time_ms |
| 4.5 Waiting | Purely frontend indicator | Backend: actual latency in AI logs |
| 4.6 Session Persistence | MySQL retains highlights/position, J2 session status | Chat history NOT persisted |
| 4.7 Network Failure | Error patterns in api-error.log | Fire-and-forget endpoints mask failures |

---

## Phase 5: Verdict -- Backend Telemetry

These queries provide data that can corroborate or contradict Wolf's subjective experience.

### 5.1 Promise vs. Reality -- Backend Evidence

```bash
# "Every highlight updates the model" -- Did it?
# Compare highlight count to lattice node count:
HIGHLIGHTS=$(mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -sN -e \
  "SELECT COUNT(*) FROM user_book_notes WHERE user_id=1 AND book_id=25 AND note_type='highlight';")
LATTICE_NODES=$(curl -s "http://localhost:8003/lattice/users/1/lattice" | jq '.total_count')
echo "Highlights: $HIGHLIGHTS, Lattice nodes: $LATTICE_NODES"
# If lattice_nodes << highlights, some updates failed silently

# "Tracks mental models behind the scenes" -- What does the model look like?
curl -s "http://localhost:8003/lattice/users/1/lattice/graph" | jq '[.nodes[] | {name: .display_name, type: .node_type, sensitivity, bandwidth, precision, confidence}]'

# "Reduces friction / handles bookkeeping" -- How many API errors occurred?
# Count errors during the session:
docker exec pyri_web_2026_claude grep -c "ERROR" /var/www/html/log/api-error.log
```

### 5.2 Behavioral Signal Summary

```bash
# Full behavioral signal log for the session:
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT event_type, trigger_type, LEFT(content, 60) as content, created_at
   FROM journey2_behavioral_signals
   WHERE user_id=1
   ORDER BY created_at DESC LIMIT 20;"

# Aggregate: How did Wolf interact?
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT trigger_type, COUNT(*) as count
   FROM journey2_behavioral_signals
   WHERE user_id=1
   GROUP BY trigger_type;"
```

### 5.3 Chat Quality Audit

```bash
# Review chat interactions (if logged to PostHog or DB):
# PostHog events captured during session:
#   - session_started (book_id, chapter_id)
#   - preread_completed (duration_ms, sections_count)
#   - chat_message (tools_used, routing_layer, confidence, processing_time_ms)
#   - session_ended (duration_minutes, transcript_turns)

# AI service logs will contain:
#   - Routing decisions (which tools were selected and why)
#   - Tool results (what vector search returned)
#   - Processing times per tool and total
#   - Model used for each response
```

### 5.4 Research Instrument Data

```bash
# The data that WOULD be useful for Wolf's research:
# 1. Highlight timing sequence (when did she highlight, in what order?)
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT character_start, character_end, LEFT(selected_text, 50), created_at
   FROM user_book_notes
   WHERE user_id=1 AND book_id=25
   ORDER BY created_at;"

# 2. Question sequence (what did she ask, in what order?)
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT LEFT(content, 80), created_at
   FROM journey2_behavioral_signals
   WHERE user_id=1 AND trigger_type='question'
   ORDER BY created_at;"

# 3. Lattice evolution (how did the model change over time?)
# This requires checking individual node evolution:
curl -s "http://localhost:8003/lattice/users/1/lattice" | jq '[.nodes[] | .canonical_name]' | head -5
# Then for each concept:
# curl -s "http://localhost:8003/lattice/users/1/lattice/<canonical_name>/evolution"

# 4. Time-on-page signals (if captured)
mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri -e \
  "SELECT event_type, content, created_at
   FROM journey2_behavioral_signals
   WHERE user_id=1 AND event_type IN ('scroll', 'time_on_page')
   ORDER BY created_at;"
```

---

## Known Codebase Bugs

**KNOWN BUG: chat.php chapter context**

`apps/web/api/journey2/chat.php` lines 110-119 look for `$sessionStatus['current_chapter_id']`, but `SessionService::getSessionStatus()` returns `chapter_id` (not `current_chapter_id`). This means `$chapterNumber` and `$chapterTitle` will likely be null in chat requests, so the AI service may not know what chapter Wolf is reading. This directly impacts Test 2.7/2.8 (chat quality).

---

## Preemptive Issue Detection Checklist

Run these BEFORE Wolf begins testing. Each check flags an issue she will encounter.

| # | Check | Command | Issue if Failed |
|---|-------|---------|-----------------|
| P1 | AI service reachable | `curl -s http://localhost:8003/health` | Chat and highlights won't work |
| P2 | Neo4j connected | `curl -s http://localhost:8003/lattice/health \| jq .neo4j_connected` | Knowledge graph will be empty |
| P3 | Book has chapters | `curl -s "http://localhost:8090/api/reading-interface---?action=get_table_of_contents&book_id=25" -H "Authorization: Bearer test-jwt-token-for-puppeteer" -H "User-Agent: Puppeteer" \| jq '.chapters \| length'` | Wolf sees blank reading area |
| P4 | Book has content chunks | `docker exec pyri_postgres_2026_claude psql -U pyri -d pyri_chat -c "SELECT COUNT(*) FROM book_chunks WHERE book_id=25;"` | Vector search returns nothing, chat is generic |
| P5 | Anthropic API key valid | Check AI service startup logs for key validation | All LLM calls will fail |
| P6 | No stale session blocking | Check for `status='preparing'` sessions that may block new ones | Pre-read may not start |
| P7 | Redis accessible | `redis-cli -p 6381 ping` | Caching failures (non-fatal but slower) |
| P8 | PostgreSQL healthy | `docker exec pyri_postgres_2026_claude psql -U pyri -d pyri_chat -c "SELECT 1;"` | Vector search fails, chat gives generic responses |

---

## Backend Findings File Format

After testing, write findings to: `wolf-test-backend-findings.md`

Use this format:

```markdown
# Wolf UX Test -- Backend Findings

**Date:** YYYY-MM-DD
**Session ID:** <journey2_session_id>
**Duration:** <start_time> to <end_time>

## Pre-Test Health Check Results

| Service | Status | Notes |
|---------|--------|-------|
| Web App | OK/FAIL | |
| AI Service | OK/FAIL | |
| Neo4j | OK/FAIL | |
| Redis | OK/FAIL | |
| Book data | OK/FAIL | Chapters: N, Chunks: N |

## API Call Log Summary

| Endpoint | Call Count | Avg Latency | Errors |
|----------|-----------|-------------|--------|
| get_book_info | | | |
| get_chapter_content | | | |
| session/start | | | |
| session/prepare | | | |
| save_note | | | |
| highlight-trigger | | | |
| /chat | | | |
| knowledge-graph query | | | |

## Lattice State

- Nodes before test: N
- Nodes after test: N
- Nodes created during test: N
- Edges created: N
- Shadow targets (active): N
- Shadow targets (achieved): N

## Chat Interactions

| # | Query Preview | Tools Used | Latency (ms) | Routing Layer |
|---|--------------|------------|--------------|---------------|
| 1 | | | | |

## Errors Captured

| Time | Source | Error | Impact on Wolf |
|------|--------|-------|----------------|
| | | | |

## Silent Failures (Wolf Never Saw These)

| Time | System | Failure | What Wolf Missed |
|------|--------|---------|-----------------|
| | | | |

## Correlation with Wolf's Subjective Report

| Wolf Said | Backend Evidence | Match? |
|-----------|-----------------|--------|
| "Response was slow" | processing_time_ms = X | |
| "Visualization was empty" | lattice node count = 0 | |
| "Highlight didn't seem to do anything" | bayesian update returned no_change | |
```

---

## Complete Test-to-Observable Map (All 36 Tests)

| Wolf Test # | Test Name | Primary Backend Observable | Secondary Observable |
|-------------|-----------|---------------------------|---------------------|
| 1.1 | Page Load | `get_book_info` 200 OK, < 500ms | MySQL connection health |
| 1.2 | First Impression | `get_chapter_content` returns HTML | book_content table populated |
| 1.3 | Visual Accessibility | None (CSS only) | -- |
| 1.4 | Orientation | None (frontend only) | -- |
| 1.5 | Book Identification | `get_book_info` title/author fields | books table row for id=25 |
| 1.6 | Pyri's Presence | `session?action=start` succeeds | journey2_sessions row created |
| 1.7 | What Do I Do First | None (frontend only) | -- |
| 2.1 | Reading Comfort | None (CSS only) | -- |
| 2.2 | Scroll/Navigation | `update_reading_position` fires | user_reading_progress updated |
| 2.3 | Uninterrupted Flow | No unsolicited API calls | AI service logs quiet |
| 2.4 | Highlighting | `save_note` returns 200 | user_book_notes row created |
| 2.5 | After Highlighting | `highlight-trigger` fires, bayesian update runs | Lattice node count increases |
| 2.6 | Attempting Chat | `POST /chat` receives request | Session exists and is active |
| 2.7 | Chat Quality | AI `/chat` response, tools_used, latency | Routing confidence > 0.5 |
| 2.8 | Deeper Question | Same + conversation_history passed | Multi-tool routing used |
| 2.9 | Notes | `save_note` / `update_note` succeed | user_book_notes persisted |
| 2.10 | Distraction | No backend interruptions | -- |
| 3.1 | Finding Visualization | None until she navigates | -- |
| 3.2 | Visualization Impression | `get_user_graph` returns nodes | Lattice node_count > 0 |
| 3.3 | Terminology Audit | Node `display_name` vs `canonical_name` | Are names human-readable? |
| 3.4 | Single Node | Node data in graph response | Properties have non-zero values |
| 3.5 | Connections | `edges` array in graph response | Edge count > 0 |
| 3.6 | Getting Back | None (frontend navigation) | -- |
| 4.1 | Unexpected Click | Watch for accidental API calls | -- |
| 4.2 | Gibberish Chat | Chat processes without error | Response is graceful |
| 4.3 | Rapid Highlights | Concurrent bayesian-update calls | Neo4j conflicts, rate limits |
| 4.4 | Long Message | Chat with high token count | processing_time_ms may spike |
| 4.5 | Waiting | Frontend indicator only | Actual AI latency in logs |
| 4.6 | Session Persistence | MySQL retains data, session resumes | Chat history NOT persisted |
| 4.7 | Network Failure | Error patterns in logs | Fire-and-forget masks failures |
| 5.1 | Promise vs Reality | Highlight-to-node ratio | Error count during session |
| 5.2 | Mentor Test | Chat routing + tool usage quality | -- |
| 5.3 | Golden Calf Test | No backend metric (subjective) | -- |
| 5.4 | Research Instrument | Behavioral signals completeness | Temporal data availability |
| 5.5 | Leaving Behind | No backend metric (subjective) | -- |
| 5.6 | What to Tell Haihao | Aggregate all backend findings | -- |

---

*End of Backend Observer Protocol*
