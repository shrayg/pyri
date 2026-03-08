# Chat Agent Implementation Summary

**Date:** 2026-01-28
**Status:** Code complete, needs Docker rebuild for testing

## What Was Built

### 1. Infrastructure (Phase 1)

| File | Purpose |
|------|---------|
| `docker-compose.claude.yml` | Added PostgreSQL container (pgvector) on port 5433 |
| `apps/ai/scripts/init_postgres.sql` | Schema for chat_transcripts, book_chunks, routing_logs |
| `apps/ai/requirements.txt` | Added psycopg, pgvector, semantic-router, brave-search |
| `apps/ai/app/config.py` | Added PostgreSQL, Brave Search, chat LLM configs |

### 2. Tools (Phase 2)

| File | Purpose |
|------|---------|
| `apps/ai/app/tools/vector_search.py` | Search book content via pgvector |
| `apps/ai/app/tools/web_search.py` | Web search via Brave Search API |
| `apps/ai/app/tools/lattice_search.py` | Search user's knowledge graph (Neo4j) |
| `apps/ai/app/tools/registry.py` | Tool definitions and dispatch |

### 3. Router (Phase 3)

| File | Purpose |
|------|---------|
| `apps/ai/app/agents/router.py` | 3-layer routing: pattern → embedding → Haiku LLM |

**Routing Layers:**
- Layer 1: Pattern matching (<1ms) - High confidence keyword patterns
- Layer 2: Semantic Router (5-50ms) - Embedding similarity to templates
- Layer 3: Claude Haiku (100-150ms) - LLM fallback for ambiguous queries

### 4. Chat Agent (Phase 4)

| File | Purpose |
|------|---------|
| `apps/ai/app/agents/chat_agent.py` | Agentic chat loop with tool execution |
| `apps/ai/app/routers/chat_router.py` | FastAPI `/chat` endpoint |
| `apps/web/api/journey2/chat.php` | PHP proxy to AI service |
| `apps/web/components/journey2/DSPyClient.php` | Added `chat()` method |

### 5. Frontend (Phase 5)

| File | Purpose |
|------|---------|
| `apps/web/s3/assets/js/journey2/components/AskPyriTab.js` | Updated to use new chat endpoint, show tool usage |

### 6. Persistence (Phase 6)

| File | Purpose |
|------|---------|
| `apps/ai/app/services/postgres_service.py` | PostgreSQL connection + vector search |
| `apps/ai/app/services/transcript_service.py` | Chat history persistence with embeddings |

## Architecture

```
┌─────────────────────────────────────────────────────────────────────┐
│                           Frontend (JS)                              │
│                         AskPyriTab.js                                │
└─────────────────────────────────────────────────────────────────────┘
                                 │
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│                      PHP Proxy Layer                                 │
│                 /api/journey2/chat.php                               │
│           (Auth, session lookup, context building)                   │
└─────────────────────────────────────────────────────────────────────┘
                                 │
                                 ▼
┌─────────────────────────────────────────────────────────────────────┐
│                    AI Service (FastAPI)                              │
│                    /chat endpoint                                    │
├─────────────────────────────────────────────────────────────────────┤
│  QueryRouter                                                         │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────────────────────┐  │
│  │ L1: Pattern │→ │ L2: Embed   │→ │ L3: Haiku LLM              │  │
│  │   (<1ms)    │  │  (5-50ms)   │  │   (100-150ms)              │  │
│  └─────────────┘  └─────────────┘  └─────────────────────────────┘  │
├─────────────────────────────────────────────────────────────────────┤
│  ChatAgent                                                           │
│  1. Route query → decide tools                                       │
│  2. Execute tools (parallel)                                         │
│  3. Synthesize response with Claude                                  │
├─────────────────────────────────────────────────────────────────────┤
│  Tools                                                               │
│  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐                  │
│  │vector_search│  │ web_search  │  │lattice_search│                  │
│  │ (pgvector)  │  │  (Brave)    │  │   (Neo4j)    │                  │
│  └─────────────┘  └─────────────┘  └─────────────┘                  │
└─────────────────────────────────────────────────────────────────────┘
                                 │
                    ┌────────────┼────────────┐
                    ▼            ▼            ▼
              PostgreSQL      Brave       Neo4j
              (pgvector)      Search      (Lattice)
```

## Configuration

### Docker Ports (Claude Environment)

| Service | Port |
|---------|------|
| Web | 8090 |
| AI | 8003 |
| MySQL | 3309 |
| **PostgreSQL** | **5433** (new) |
| Redis | 6381 |
| MLflow | 5003 |

### Environment Variables (new)

```env
POSTGRES_HOST=postgres-2026-claude
POSTGRES_PORT=5432
POSTGRES_USER=pyri
POSTGRES_PASSWORD=pyri_pg_pw
POSTGRES_DB=pyri_chat
BRAVE_API_KEY=<your-brave-api-key>
```

## To Test

### 1. Rebuild Docker Containers

```bash
cd /Volumes/D_D/dev/Pyri_Claude/pyri_2026
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d --build
```

### 2. Verify Services

```bash
# Check all containers
docker ps --filter "name=pyri_"

# Check PostgreSQL specifically
docker logs pyri_postgres_2026_claude

# Check AI service has new endpoint
curl -s http://localhost:8003/chat/health | jq
```

### 3. Test Chat API

```bash
curl -X POST "http://localhost:8090/api/journey2/chat" \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -d '{
    "query": "What does the book say about entropy?",
    "session_id": "test-session-123"
  }'
```

### 4. Browser Test

1. Open http://localhost:8090/reading-interface?book_id=25
2. Set auth: `localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer')`
3. Open Ask Pyri tab
4. Send a message
5. Verify tool usage indicator appears

## Known Limitations

1. **Book chunks not indexed** - Vector search requires book content to be embedded and stored in PostgreSQL `book_chunks` table
2. **Brave API key required** - Web search needs `BRAVE_API_KEY` in `.env`
3. **No streaming** - Per requirements, prototype uses typing indicator instead of streaming

## Next Steps

1. Add book indexing pipeline (embed book content → PostgreSQL)
2. Add .env entry for BRAVE_API_KEY
3. Run browser behavior tests after Docker rebuild
4. Add CSS for `.pyri-tool-usage` indicator
