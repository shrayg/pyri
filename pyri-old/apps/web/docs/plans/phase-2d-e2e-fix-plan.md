# Phase 2D: E2E Integration Fix Plan

**Created:** 2026-01-22
**Author:** Claude Code
**Branch:** `feature/journey-2-phase-0`

---

## Executive Summary

Browser-based E2E testing revealed gaps between the tested APIs and the actual user experience. While Phase 2C API tests pass, the full reading experience has integration issues.

---

## Verified Issues

### Issue 1: Composer Autoload Missing (FIXED)
**Status:** ✅ RESOLVED

**Problem:** `Chat\Client\` and `Persona\Client\` namespaces were defined in `composer.json` but not present in `vendor/composer/autoload_psr4.php`.

**Root Cause:** Autoloader not regenerated after adding namespace mappings.

**Fix Applied:**
```bash
docker exec pyri_app_claude bash -c "cd /var/www/html && composer dump-autoload"
```

**Verification:** `list_objectives` API now returns HTTP 200 with `{"success":true,"data":{"objectives":[]}}`.

---

### Issue 2: Chat Microservice Not Running
**Status:** ❌ BLOCKING

**Problem:** The `pyri-chat` container exists but runs `tail -f /dev/null` instead of the Node.js application.

**Evidence:**
```bash
$ docker exec pyri-chat ps aux
PID   USER     TIME  COMMAND
  1   node     0:06  tail -f /dev/null

$ curl http://pyri-chat:3000/health
Connection refused
```

**Impact:**
- `generate_objective` fails with "Connection refused"
- `approve_objective` fails
- `complete_session` fails
- All reading objective features broken

**Root Cause:** `docker-compose.yml` line 54:
```yaml
command: tail -f /dev/null  # Keep container running for development
```

---

### Issue 3: WebSocket Service Not Running
**Status:** ⚠️ NON-BLOCKING (deferred)

**Problem:** Console shows continuous WebSocket connection errors.

**Evidence:**
```
Socket connection error: websocket error
ThoughtCaptureManager: Failed to initialize socket
```

**Impact:** ThoughtCapture feature (real-time thought logging) doesn't work.

**Note:** This is a separate feature from Journey 2 core flow and can be deferred.

---

## Fix Options

### Option A: Start Chat Microservice (Recommended for Quick Fix)

**Effort:** Low (1-2 hours)
**Risk:** Low

**Steps:**
1. Build the Chat Microservice TypeScript
2. Start the Node.js server
3. Verify connectivity from PHP container

**Commands:**
```bash
# 1. Build the app inside container
docker exec pyri-chat npm run build

# 2. Start the server (or modify docker-compose to auto-start)
docker exec -d pyri-chat npm run start

# 3. Verify
docker exec pyri_app_claude curl http://pyri-chat:3000/health
```

**Alternative - Modify docker-compose.yml:**
```yaml
# Change line 54 from:
command: tail -f /dev/null
# To:
command: npm run start
```

---

### Option B: Migrate Objectives to DSPy Service (Recommended for Long-term)

**Effort:** Medium (4-8 hours)
**Risk:** Medium

**Rationale:** Journey 2 already uses DSPy for response generation. Adding objective generation creates a unified AI backend.

**Steps:**
1. Create `/dspy/objective-generate` endpoint in DSPy service
2. Create `ObjectiveGenerationModule` in `services/dspy/app/modules/`
3. Update `reading-interface---.php` to call DSPy instead of Chat Microservice
4. Keep Chat Microservice as fallback

**New DSPy Endpoint Schema:**
```python
class ObjectiveGenerateRequest(BaseModel):
    user_id: int
    book_id: int
    chapter_id: Optional[int] = None
    current_position: Optional[int] = None
    reading_history: Optional[List[str]] = None
    message: Optional[str] = None  # For adjustments

class ObjectiveGenerateResponse(BaseModel):
    objective: str
    reasoning: str
    run_id: str
    latency_ms: int
    model: str
```

---

### Option C: Hybrid Approach (Recommended)

**Effort:** Medium (3-4 hours)
**Risk:** Low

**Phase 1 (Immediate):** Get Chat Microservice running for quick fix
**Phase 2 (Next Sprint):** Migrate objectives to DSPy for unified architecture

---

## Recommended Implementation Plan

### Immediate (Today)

1. **Start Chat Microservice**
   ```bash
   # Build TypeScript
   docker exec pyri-chat npm run build

   # Start in background
   docker exec -d pyri-chat node dist/index.js
   ```

2. **Verify Objectives Work**
   ```bash
   curl -X POST "http://localhost:8080/api/reading-interface---?action=generate_objective" \
     -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
     -H "Content-Type: application/json" \
     -d '{"book_id": 25}'
   ```

3. **Browser Test**
   - Refresh reading interface
   - Click "Generate" button on Objectives tab
   - Verify objective appears for approval

### Short-term (This Week)

4. **Update docker-compose for Persistence**
   - Change `command` to auto-start the service
   - Or create a startup script

5. **Add E2E Test Coverage**
   - Add browser-based test for objectives flow
   - Add test for Ask Pyri chat
   - Verify session lifecycle in browser

### Medium-term (Next Sprint)

6. **Migrate Objectives to DSPy** (Optional)
   - Unified AI backend
   - Removes Chat Microservice dependency for Journey 2

---

## Test Verification Checklist

After fixes, verify:

- [ ] `list_objectives` returns empty array (HTTP 200)
- [ ] `generate_objective` returns objective text (HTTP 200)
- [ ] Browser: "Generate" button shows loading state
- [ ] Browser: Generated objective appears for approval
- [ ] Browser: "Approve" saves objective
- [ ] Browser: Approved objective shows in list
- [ ] `Ask Pyri` chat continues to work
- [ ] Session summary works on "Complete Session"

---

## Files to Modify

| File | Change |
|------|--------|
| `pyri_2025_chat/docker-compose.yml` | Change `command` to start server |
| None required for Option A | Just start the service |

---

## Dependencies

- Chat Microservice requires PostgreSQL (already running as `ai-postgres`)
- Chat Microservice requires Redis (already running as `pyri-redis`)
- Chat Microservice needs `.env` configured (already exists)

---

## Additional Finding: Database Synchronization Issue

**Problem:** Book ID 25 ("A Brief History of Intelligence") exists in the main MySQL database but NOT in the Chat service PostgreSQL database.

**Evidence:**
```sql
-- Main MySQL (pyri_mysql_dev)
SELECT id, title FROM books WHERE id = 25;  -- Returns 1 row

-- Chat PostgreSQL (ai-postgres)
SELECT id, title FROM books WHERE id = 25;  -- Returns 0 rows
```

**Impact:** Even with Chat Microservice running, objectives generation fails with:
```
UserBook with user ID 1 and book ID 25 not found
```

**Root Cause:** Books are added to MySQL via the main app, but there's no automatic sync to the Chat service PostgreSQL.

**Fix Options:**

### Option A: Sync book to Chat DB (Quick Fix)
Manually insert book 25 into Chat service database using the Chat service's book upload API.

### Option B: Create Sync Mechanism (Proper Fix)
Add a webhook/event system to sync new books from MySQL to Chat PostgreSQL.

### Option C: Use DSPy for Objectives (Best Long-term)
Migrate objectives feature to DSPy service which uses the same MySQL database.

---

## Rollback Plan

If Chat Microservice has issues:
1. Stop the service: `docker exec pyri-chat pkill node`
2. Objectives will show "Failed to generate" (graceful degradation)
3. Core reading and Ask Pyri features continue to work (use DSPy)

---

## Success Criteria

1. User can generate reading objectives via UI
2. User can approve/edit objectives
3. User can complete reading session with summary
4. No console errors related to objectives
5. All Phase 2C API tests still pass
