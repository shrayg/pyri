# Plan: Pyri as Study Companion — Deployed by Monday Feb 10

**Author:** Claude Code (Planning Session)
**Date:** 2026-02-05
**Status:** Draft v3 (Revised after Momus Round 2 review)
**Target:** By Monday Feb 10, Haihao can use Pyri to begin studying computational cognitive science with a living study plan, marks, and persistent data.

**Repository context:** This plan is authored in `/Volumes/D_D/dev/mental-models-book/` (a reading journal repo). All implementation work happens in the Pyri codebase at `/Volumes/D_D/dev/Pyri_Claude/pyri_2026/`. File paths in this document refer to the Pyri codebase unless otherwise noted.

**Revision notes (v3):** Addressed Momus Round 2 critique — added repository context, corrected file paths, corrected container names and migration command, resolved Neo4j password contradiction, added chat history fix fallback.

**Revision notes (v2):** Addressed Momus Round 1 critique — added fallback plan, cut scope to fit 4 days, added production environment setup, reconciled deployment approach, audited existing code before defining tasks.

---

## 1. The Vision

Pyri becomes Haihao's AI mentor for studying computational cognitive science and mental representation. The system maintains a personalized study plan (target mental model filtered by Haihao's goals as Pyri's founder), captures every interaction as raw data, and adapts as algorithms improve.

**Dual purpose:**
1. Learn the field of computational cognitive science / mental representation
2. Use the experience to refine Pyri itself — every friction point becomes a feature requirement

**Design principle:** AI handles extraneous cognitive load (organization, finding materials, tracking progress, identifying gaps). Human does the desirable difficulty (reading, wrestling with arguments, forming opinions, connecting to Pyri's architecture).

---

## 2. What Exists Today (from Codebase Scan)

| Component | Status | Key Files | Notes |
|-----------|--------|-----------|-------|
| Docker infrastructure | Production-ready | `docker-compose.yml`, `docker-compose.claude.yml` | Multi-container: web, MySQL, PostgreSQL, AI, Neo4j, Redis, MLflow |
| Reading interface | Working locally | `apps/web/s3/reading-interface.html`, `apps/web/s3/assets/js/reading-interface-modules/` | EPUB/PDF rendering, highlights, notes, TOC |
| Ask Pyri chat | Working locally | `apps/ai/app/routers/chat_router.py`, `apps/web/s3/assets/js/pyri-chat.js` | LLM-powered, tool orchestration, markdown |
| Chat history persistence | **BROKEN** | `apps/ai/app/services/transcript_service.py`, `apps/web/s3/assets/js/open-api/generated/pyri.api/src/api/ChatApi.js` | Wolf test confirmed: conversations vanish on navigation. Backend has transcript service but it is not being called correctly or frontend is not loading history. |
| Knowledge graph (Lattice) | Working locally | `apps/ai/app/core/lattice_database.py`, Neo4j | 100+ nodes, Bayesian updates via `/dspy/bayesian-update` |
| Target mental model | Partially implemented | `/dspy/target-delta` endpoint | Chapter-level pre-read exists |
| Book import | Working | `apps/web/api/library---gutenberg-import.php`, `apps/web/books/` | Gutenberg API + manual upload. EPUB parser exists. |
| Reading objectives | Partially broken | `journey2_objectives` table exists | API route returns 404. Non-blocking. |
| Scroll/progress tracking | Exists | `apps/web/s3/assets/js/reading-interface-modules/ProgressTracker.js` | Already tracks scroll position — can extend for reading speed |
| Deploy script | Targets pyri_2025 | `apps/web/deploy.sh` (711 lines) | **Incompatible** with pyri_2026 service names, ports, directory structure |

---

## 3. Scope: Three Tiers

### Tier 1: Must Have (Cannot Study Without These)

| # | Feature | Why It's Blocking |
|---|---------|-------------------|
| M1 | **Deploy to pyri.app** (or localhost fallback) | Data must persist. See Section 5 for fallback. |
| M2 | **Fix chat history persistence** | Wolf test confirmed: conversations vanish. Study companion that forgets is useless. |
| M3 | **Import Griffiths books** | "Laws of Thought" and "Bayesian Models of Cognition" EPUBs into Pyri's library. |
| M4 | **Mark button** | One-tap "I'm not following" during reading. Stores position + timestamp + surrounding content. |
| M5 | **Study Plan page** | Shows reading map (which books/chapters, in what order), current position, progress. |
| M6 | **High-signal event logging** | Log highlights, marks, chat messages, session start/end to `user_events` table. |

### Tier 2: Should Have (Significantly Improves Experience)

| # | Feature | Value | Can Defer? |
|---|---------|-------|-----------|
| S1 | **Heartbeat indicator (Phase 0)** | Static green dot, shows marks list on click. No heuristic estimation yet. | Yes — marks alone provide the confusion signal |
| S2 | **Reading speed logging** | Extend existing `ProgressTracker.js` to log scroll position every 5s to `user_events` | Yes — future Heartbeat training data, not needed for studying |
| S3 | **Mark → Ask Pyri integration** | Click a mark → opens chat pre-filled with context | Yes — user can manually ask about a passage |

### Tier 3: Nice to Have (Defer)

| # | Feature | Value |
|---|---------|-------|
| N1 | Integration mode (post-session mark walk-through) | Simulate via Ask Pyri chat for now |
| N2 | Content concept graph (auto-extract on import) | Future Heartbeat Phase 2 |
| N3 | Study Plan auto-suggestions from lattice gaps | Manual for now |
| N4 | Readwise API integration | Manual EPUB export works |
| N5 | Heartbeat with heuristic estimation (Phase 1) | Needs reading speed baseline data first |

---

## 4. Architecture Decisions

### 4.1 Raw Data as Source of Truth

**Principle:** Store all raw interactions. Derived structures (lattice, cognitive load estimates, gap diagnosis) are computed FROM raw data and can be recomputed when algorithms change.

```
RAW DATA (immutable)              DERIVED (recomputable)
─────────────────────             ────────────────────────
highlights                   ──→  lattice nodes/edges
marks                        ──→  gap diagnosis
chat transcripts             ──→  understanding estimates
reading speed timeseries     ──→  cognitive load history
session events               ──→  study plan progress
```

**When algorithms change:**
1. New algorithm reads raw data from the beginning
2. Produces new derived structures
3. Old derived structures archived (not deleted)
4. User can compare: "did the new extraction find things the old one missed?"

**Implementation:** All raw events go to a single `user_events` table:
```sql
CREATE TABLE user_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  session_id VARCHAR(64),
  book_id INT,
  event_type ENUM('highlight', 'mark', 'chat_message', 'session_start',
                   'session_end', 'scroll_position', 'objective_set',
                   'lattice_update', 'heartbeat_correction'),
  event_data JSON NOT NULL,
  content_position JSON,
  timestamp DATETIME(3) NOT NULL,
  INDEX idx_user_session (user_id, session_id),
  INDEX idx_user_book (user_id, book_id),
  INDEX idx_user_type_time (user_id, event_type, timestamp)
);
```

Note: Composite index `idx_user_type_time` supports "reading speed in last 60s for this user" queries efficiently. MySQL is adequate for single-user scale; if time-series volume grows, migrate to TimescaleDB or ClickHouse.

### 4.2 Study Plan Storage

```sql
CREATE TABLE study_plan_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  plan_id VARCHAR(64) NOT NULL,
  content_type ENUM('book_chapter', 'paper', 'lecture', 'podcast', 'concept'),
  content_ref JSON,
  parent_id INT,
  sort_order INT,
  status ENUM('not_started', 'in_progress', 'completed', 'skipped') DEFAULT 'not_started',
  priority ENUM('critical', 'high', 'medium', 'low', 'someday') DEFAULT 'medium',
  title VARCHAR(255),
  description TEXT,
  estimated_time_minutes INT,
  actual_time_minutes INT,
  target_lattice_nodes JSON,
  prerequisite_items JSON,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME,
  completed_at DATETIME,
  INDEX idx_user_plan (user_id, plan_id),
  INDEX idx_status (status)
);
```

### 4.3 Marks Storage

```sql
CREATE TABLE marks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  session_id VARCHAR(64),
  book_id INT NOT NULL,
  chapter_id INT,
  paragraph_index INT,
  character_offset INT,
  surrounding_content TEXT,
  heartbeat_state VARCHAR(20),
  load_score DECIMAL(3,2),
  gap_diagnosis TEXT,
  bridge_concept TEXT,
  resolved BOOLEAN DEFAULT FALSE,
  resolved_at DATETIME,
  created_at DATETIME(3) NOT NULL,
  INDEX idx_user_book (user_id, book_id),
  INDEX idx_session (session_id)
);
```

---

## 5. Risk Management and Fallbacks

### 5.1 Critical Risk: Peter / Server Access

**Risk:** Peter unavailable Thursday, or server has insufficient resources (< 4GB RAM for the full Docker stack).

**Fallback: Local-Only Monday.** If pyri.app deployment is blocked:
1. Haihao runs Pyri locally via Docker (`docker compose up`)
2. All features work identically on localhost:8090
3. Data persists in local Docker volumes
4. When server becomes available, migrate data via MySQL dump + Neo4j export
5. **This guarantees Haihao can study on Monday regardless of server issues**

**Minimum viable Monday (if everything goes wrong):**
- Pyri running on localhost
- Griffiths books imported
- Chat history fixed
- Marks working
- Study plan seeded (even as a markdown file if the UI isn't ready)

### 5.2 Risk: Book Import Fails

**Risk:** Griffiths EPUBs have DRM, non-standard formatting, or parser issues.

**Fallback:**
- Try PDF import instead (Pyri supports both)
- If both fail: read in Readwise, use Ask Pyri chat to discuss without in-app reading. Study plan still tracks progress.

### 5.3 Risk: Heartbeat Too Complex for Timeline

**Risk:** Heartbeat Phase 0 takes longer than allocated.

**Fallback:** Heartbeat is Tier 2. Drop it entirely. Marks provide the confusion signal. Heartbeat becomes Week 2 work. Study plan + marks + chat is sufficient for studying.

### 5.4 Risk: Study Plan UI Takes Too Long

**Risk:** Frontend page takes more than the allocated time.

**Fallback:** Seed the study plan as a structured markdown file in Pyri's library or as a pinned note. Haihao can see the plan and manually track progress. Build the proper UI in Week 2.

### 5.5 Time Buffer

Day 4 (Sunday) includes 4 hours of explicit buffer for bugs, deployment issues, and the inevitable "works locally but not on server" debugging.

---

## 6. Production Environment Setup

This section addresses everything needed to go from local Docker to production on pyri.app.

### 6.1 Deployment Approach

**Decision: Do NOT adapt the legacy `deploy.sh`.** The existing deploy script targets pyri_2025 with incompatible service names (`pyri_app`, `pyri_mysql`), port schemes (8080), and directory structures (`/var/www/html/pyri_2025`). The pyri_2026 codebase uses entirely different Docker Compose service names and container names with `_claude` suffix (e.g., `pyri_web_2026_claude`, `pyri_mysql_2026_claude`, `pyri_postgres_2026_claude`).

**Instead: Write a simple new deploy script** for pyri_2026 that:
1. SSHs to server
2. Pulls latest code (git pull or rsync)
3. Runs `docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d --build`
4. Runs migrations: `docker exec pyri_web_2026_claude vendor/bin/phinx migrate`
5. Verifies health: `curl https://pyri.app/api/health`

This is ~50 lines of bash, not 711.

### 6.2 Server Requirements

| Resource | Minimum | Recommended |
|----------|---------|-------------|
| RAM | 4 GB | 8 GB |
| Disk | 20 GB | 50 GB |
| CPU | 2 cores | 4 cores |

If server has < 4GB RAM: disable MLflow container (not needed for studying), reduce Neo4j heap to 512MB. This brings minimum to ~2.5GB.

### 6.3 Production Environment Variables

Create `.env.production` on the server with:

```
# Database
DB_PASSWORD=<generate strong password>
POSTGRES_PASSWORD=<generate strong password>

# AI Service
OPENAI_API_KEY=<from existing .env>
ANTHROPIC_API_KEY=<from existing .env>

# Neo4j — docker-compose.claude.yml currently hardcodes NEO4J_AUTH=neo4j/password.
# For production: override here with a strong password AND update docker-compose.claude.yml
# to use ${NEO4J_AUTH} instead of the hardcoded value.
NEO4J_AUTH=neo4j/<generate strong password>

# Vector encryption
VECTOR_ENCRYPTION_KEY=<from existing .env>

# Analytics (optional)
POSTHOG_API_KEY=<from existing .env>

# Domain
APP_URL=https://pyri.app
```

### 6.4 SSL/HTTPS

Use Certbot with Let's Encrypt:
```bash
sudo certbot --nginx -d pyri.app
```
Or configure in the Docker reverse proxy (if using Traefik/nginx-proxy).

### 6.5 DNS Configuration

After Peter provides current DNS setup:
- Set A record: `pyri.app → <server IP>`
- Or CNAME if behind a load balancer
- Allow up to 24 hours propagation (typically 5-15 minutes)

### 6.6 Neo4j Initialization

Neo4j self-initializes on first start with an empty database. The existing lattice data (100+ nodes from local development) can be migrated via:
1. Export from local: `apps/ai/lattice-export.json` (already exists, 69KB)
2. Import on server via the lattice API: `POST /users/{user_id}/lattice/update`
3. Or use `neo4j-admin database import` for bulk import

### 6.7 PostgreSQL Initialization

The init script exists at `apps/ai/scripts/init_postgres.sql`. Verify it runs on first container start via Docker entrypoint. If not, run manually:
```bash
docker exec pyri_postgres_2026_claude psql -U pyri -d pyri_chat -f /scripts/init_postgres.sql
```

### 6.8 Backup (Set Up Day 1 or Day 2)

```bash
# MySQL daily backup (add to crontab)
0 3 * * * docker exec pyri_mysql_2026_claude mysqldump -u root -p$DB_PASSWORD pyri > /backups/mysql/pyri_$(date +\%Y\%m\%d).sql

# Neo4j weekly export
0 4 * * 0 curl -X GET https://pyri.app/api/knowledge-graph---query.php?action=export > /backups/neo4j/lattice_$(date +\%Y\%m\%d).json

# PostgreSQL daily backup
0 3 * * * docker exec pyri_postgres_2026_claude pg_dump -U pyri pyri_chat > /backups/postgres/chat_$(date +\%Y\%m\%d).sql
```

---

## 7. Implementation Plan — Day by Day

### Day 1: Thursday Feb 6 — Deployment + Critical Fix

**Goal:** Pyri running on pyri.app (or localhost fallback confirmed) with persistent chat.

| # | Task | Detail | Effort | Files |
|---|------|--------|--------|-------|
| 1.1 | Talk to Peter | Get SSH creds, server specs, DNS config, pyri_2025 status | Meeting | — |
| 1.2 | **Decision gate** | If server available + >= 4GB RAM → proceed with remote deploy. Otherwise → localhost fallback (skip to 1.5) | 15 min | — |
| 1.3 | Write new deploy script | Simple 50-line script: rsync + docker compose up + migrate + verify. NOT adapting the 711-line legacy script. | 1-2 hours | `deploy-2026.sh` (new) |
| 1.4 | Deploy to server | Push code, start containers, run migrations, configure SSL, verify DNS | 2-3 hours | `docker-compose.claude.yml`, `.env.production` |
| 1.5 | Production env setup | Create `.env.production` (Section 6.3), init PostgreSQL (Section 6.7), verify Neo4j starts, migrate lattice data | 1-2 hours | `.env.production`, `init_postgres.sql` |
| 1.6 | Fix chat history | **Investigate first:** The backend has `transcript_service.py` and `ChatApi.js`. Wolf test says it's broken. Debug: is the service not being called, or is the frontend not loading history? Then fix the specific failure. **Time-box: 2 hours max on backend diagnosis.** If not solved in 2 hours, switch to localStorage-based chat history as a degraded alternative (conversations persist per-browser but not across devices). This unblocks studying while the proper backend fix becomes a separate task for Day 2. | 2-3 hours | `apps/ai/app/services/transcript_service.py`, `apps/ai/app/routers/chat_router.py`, `apps/web/s3/assets/js/pyri-chat.js` |
| 1.7 | Verify | Read a page, create highlight, chat with Pyri, navigate away, return — chat still there | 30 min | — |

**Success criteria:**
- pyri.app loads (or localhost:8090 if fallback)
- Chat persists across page navigation
- Existing books render correctly

**Estimated hours:** 7-10 hours (with Peter meeting)

### Day 2: Friday Feb 7 — Book Import + Event Logging + Marks

**Goal:** Griffiths books in Pyri. Raw event logging running. Mark button working.

| # | Task | Detail | Effort | Files |
|---|------|--------|--------|-------|
| 2.1 | Export EPUBs from Readwise | Download "Laws of Thought" and "Bayesian Models of Cognition" EPUBs | 15 min | — |
| 2.2 | Import into Pyri | Upload via library interface. If EPUB parser fails → try PDF → try manual chapter import | 30-60 min | `apps/web/api/library---.php` |
| 2.3 | Verify books render | TOC, chapter navigation, highlighting works, content displays correctly | 30 min | — |
| 2.4 | Create `user_events` table | MySQL migration with schema from Section 4.1 | 30 min | New migration file |
| 2.5 | Create `marks` table | MySQL migration with schema from Section 4.3 | 30 min | New migration file |
| 2.6 | Instrument event logging | On highlight create → write to `user_events`. On chat send/receive → write to `user_events`. On session start/end → write to `user_events`. | 2-3 hours | `apps/web/api/reading-interface---.php`, `apps/web/api/_chat.php` |
| 2.7 | Mark button | Add button to reading interface near highlight tools. Keyboard shortcut `M`. On press: capture current position, 500 chars surrounding content, store to `marks` table + `user_events`. Visual: small pin icon appears in margin at mark location. | 3-4 hours | `apps/web/s3/reading-interface.html`, `apps/web/s3/assets/js/reading-interface-modules/` (new module), `apps/web/api/reading-interface---.php` (new action) |
| 2.8 | Deploy + verify | Push updates, verify on production (or localhost) | 30 min | — |

**Success criteria:**
- Both Griffiths books readable in Pyri with correct chapter structure
- Mark button works (press M → pin appears → stored in database)
- Events flowing to `user_events` table (verify with SQL query)

**Estimated hours:** 7-9 hours

### Day 3: Saturday Feb 8 — Study Plan Backend + UI

**Goal:** Study plan visible and functional. This is the biggest new feature.

| # | Task | Detail | Effort | Files |
|---|------|--------|--------|-------|
| 3.1 | Create `study_plan_items` table | MySQL migration with schema from Section 4.2 | 30 min | New migration file |
| 3.2 | Study Plan API endpoints (PHP) | `GET /api/study-plan?action=get_plan&plan_id=X` — returns all items. `POST /api/study-plan?action=create_item` — create item. `POST /api/study-plan?action=update_item` — update status/priority/order. `DELETE /api/study-plan?action=delete_item`. Auth: JWT (same as existing endpoints). | 3-4 hours | `apps/web/api/study-plan---.php` (new) |
| 3.3 | Seed initial study plan | Insert the reading order from Section 8.3 into `study_plan_items` as seed data. Each item has title, description, priority, estimated time, content_ref (book_id + chapter_id where applicable). | 1 hour | Seed migration or PHP script |
| 3.4 | Study Plan page | New HTML page (`apps/web/s3/study-plan.html`) showing: hierarchical plan tree (phases → items), current item highlighted, status indicators (not started / in progress / completed), estimated time per item, click item → navigate to reading interface for that chapter. | 4-5 hours | `apps/web/s3/study-plan.html` (new), `apps/web/s3/study-plan.js` (new) |
| 3.5 | Navigation link | Add "Study Plan" to Pyri's main navigation (library sidebar or top nav) | 30 min | `apps/web/s3/` navigation component |
| 3.6 | Deploy + verify | Push, verify study plan page loads and items display correctly | 30 min | — |

**Success criteria:**
- Study plan page accessible from main navigation
- All Phase 1-3 items visible with correct hierarchy
- Items show status and priority
- Clicking a book chapter item navigates to reading interface

**Estimated hours:** 9-11 hours

### Day 4: Sunday Feb 9 — Integration + Polish + Buffer

**Goal:** Everything connected end-to-end. Ready for Monday.

| # | Task | Detail | Effort | Files |
|---|------|--------|--------|-------|
| 4.1 | Reading completion → Study Plan | When user completes a chapter (or manually marks it), update the corresponding study plan item status | 1-2 hours | `apps/web/api/reading-interface---.php`, `apps/web/api/study-plan---.php` |
| 4.2 | Marks list on session end | At session end (or on demand), show "You marked N moments" with links. Click a mark → shows surrounding content and a button to "Ask Pyri about this" | 2-3 hours | Reading interface modules |
| 4.3 | Heartbeat Phase 0 (Tier 2 — if time allows) | Static green pulsing dot, bottom-right. Click → shows list of marks for this session. No heuristic estimation. CSS animation + simple JS. | 2-3 hours | New module in reading-interface-modules |
| 4.4 | End-to-end testing | Full flow: open study plan → select chapter → read → highlight → mark → chat → end session → verify events logged → verify plan shows progress | 2 hours | — |
| 4.5 | **Buffer for bugs and deployment issues** | Fix whatever broke during testing. "Works locally but not on server" debugging. | **4 hours** | — |
| 4.6 | Final deploy + smoke test | Push everything, walk through full user journey on production | 1 hour | — |

**Success criteria (Section 10):** All checkboxes in Section 10 pass.

**Estimated hours:** 8-11 hours (including 4-hour buffer)

---

## 8. The Study Plan Content (What Haihao Studies)

### 8.1 Purpose-Filtered Target

The target is NOT "become an academic cognitive scientist." The target is: **"Understand computational cognitive science deeply enough to build Pyri's theoretical foundation and make sound architectural decisions."**

Filter — every item must serve at least one of:
- (A) Deepens understanding of how mental models form, transfer, and can be measured
- (B) Provides mathematical tools applicable to Pyri's architecture
- (C) Informs Pyri's intervention design (when/how to help the reader)

### 8.2 Two Strands

**Strand 1: Computational Cognitive Science (Primary)**
The field that uses math to model cognition. Directly informs Pyri's inference engine.

**Strand 2: Reading Science (Secondary)**
The field that studies how reading works. Directly informs Pyri's reading companion design.

Both strands converge on Pyri's core problem: how to measure and improve a reader's mental model.

### 8.3 Reading Order (Initial — Will Evolve)

**Phase 1: Foundations (Weeks 1-3)**

| # | Item | Source | Strand | Purpose | Priority | Est. Time | Content Source |
|---|------|--------|--------|---------|----------|-----------|----------------|
| 1.1 | "Laws of Thought" — Introduction | Griffiths (2026) | CompCogSci | Orientation: what is this field, why math for thought | Critical | 45 min | EPUB in Readwise → import to Pyri |
| 1.2 | "Laws of Thought" — Ch 8: Brain Models and Mind Models | Griffiths (2026) | CompCogSci | The bridge between J-L and computational approaches | Critical | 90 min | Same EPUB |
| 1.3 | "Laws of Thought" — Ch 12: Probability Is the New Logic | Griffiths (2026) | CompCogSci | Core argument: why Bayesian > logical frameworks | Critical | 90 min | Same EPUB |
| 1.4 | "Laws of Thought" — Ch 13: Universal Laws of Cognition | Griffiths (2026) | CompCogSci | The payoff: what the laws actually are | Critical | 90 min | Same EPUB |
| 1.5 | David Marr — "Vision" Ch 1 (Marr's 3 levels, ~10 pages) | Marr (1982) | CompCogSci | Computational / algorithmic / implementation distinction | Critical | 30 min | PDF (widely available online) → import to Pyri |
| 1.6 | J-L "Mental Models and Probabilistic Thinking" (1994) | Johnson-Laird | CompCogSci | J-L's response to the Bayesian challenge | High | 60 min | PDF from modeltheory.org → import to Pyri |
| 1.7 | Return to J-L "Mental Models" Ch 15 with new context | Johnson-Laird (1983) | CompCogSci | Re-read with landscape knowledge | High | 60 min | Already in Pyri |
| 1.8 | Kintsch "Comprehension" — Ch 1-3 | Kintsch (1998) | Reading | Construction-Integration model in full | High | 120 min | PDF or physical book → read outside Pyri, discuss in chat |

**Phase 2: Mathematical Tools (Weeks 3-5)**

| # | Item | Source | Strand | Purpose | Priority | Est. Time | Content Source |
|---|------|--------|--------|---------|----------|-----------|----------------|
| 2.1 | "Bayesian Models of Cognition" — Ch 4: Graphical Models | Griffiths et al. | CompCogSci | Your lattice IS a graphical model | Critical | 120 min | EPUB in Readwise → import to Pyri |
| 2.2 | "Bayesian Models of Cognition" — Ch 3: Bayesian Inference | Griffiths et al. | CompCogSci | Priors, likelihoods, posteriors — Pyri's update mechanism | Critical | 90 min | Same EPUB |
| 2.3 | "Bayesian Models of Cognition" — Ch 9: Growth of Knowledge | Griffiths et al. | CompCogSci | How knowledge structures grow | High | 90 min | Same EPUB |
| 2.4 | "Bayesian Models of Cognition" — Ch 13: Resource-Rational Analysis | Griffiths et al. | CompCogSci | Cognitive load formalized | Critical | 90 min | Same EPUB |
| 2.5 | "Laws of Thought" — Ch 6: Categories, Spaces, Features | Griffiths (2026) | CompCogSci | How to represent concepts mathematically | High | 90 min | Same EPUB |
| 2.6 | Spectral graph theory review (Chung, 1997 — Ch 1-2) | Chung | Both | Algebraic connectivity, Fiedler vector | Medium | 120 min | PDF → import to Pyri |

**Phase 3: Integration + Advanced (Weeks 5-8)**

| # | Item | Source | Strand | Purpose | Priority | Est. Time | Content Source |
|---|------|--------|--------|---------|----------|-----------|----------------|
| 3.1 | "Bayesian Models of Cognition" — Ch 22: A Bayesian Conversation | Griffiths et al. | Both | Conversation as inference | High | 60 min | Same EPUB |
| 3.2 | "Bayesian Models of Cognition" — Ch 20: Cognitive Development | Griffiths et al. | Both | How understanding develops | High | 90 min | Same EPUB |
| 3.3 | Susan Carey — "The Origin of Concepts" (Ch 1-3) | Carey (2009) | CompCogSci | Conceptual change | Medium | 180 min | Physical book or PDF → read outside Pyri, discuss in chat |
| 3.4 | Wolf — "Reader, Come Home" (re-read with new framework) | Wolf (2018) | Reading | Deep reading mapped to computational framework | Medium | 120 min | Already in Pyri (EPUB) |
| 3.5 | Oaksford & Chater — "Bayesian Rationality" (Ch 1-3) | O&C (2007) | CompCogSci | The Bayesian challenge to mental models | Medium | 120 min | PDF → import to Pyri |
| 3.6 | "Laws of Thought" — Ch 15: Putting It All Together | Griffiths (2026) | CompCogSci | Griffiths' synthesis | Medium | 90 min | Same EPUB |
| 3.7 | "Bayesian Models of Cognition" — Ch 14: Theory of Mind | Griffiths et al. | CompCogSci | Inverse planning — Pyri modeling reader's goals | Medium | 90 min | Same EPUB |

**Total estimated reading time:** ~30 hours across 8 weeks (~4 hours/week)

### 8.4 Content Sourcing Plan

| Source | How to Get into Pyri | Status |
|--------|---------------------|--------|
| Griffiths "Laws of Thought" | Readwise EPUB → export → upload to Pyri | Ready (in Readwise) |
| Griffiths "Bayesian Models of Cognition" | Readwise EPUB → export → upload to Pyri | Ready (in Readwise) |
| J-L "Mental Models" | Already in Pyri library | Done |
| Marr "Vision" Ch 1 | PDF available at modeltheory.org and MIT Press | Find and import |
| J-L 1994 paper | PDF at modeltheory.org | Find and import |
| Kintsch "Comprehension" | Physical book or institutional PDF | Read outside Pyri if needed |
| Carey "Origin of Concepts" | Physical book or institutional PDF | Read outside Pyri if needed |
| Oaksford & Chater | Institutional PDF | Read outside Pyri if needed |
| Chung spectral graph theory | PDF widely available | Find and import |
| Wolf "Reader, Come Home" | Already in Pyri library (EPUB) | Done |

### 8.5 How the Study Plan Evolves

The plan above is the initial seed. It changes when:

1. **Haihao reads something and discovers a new connection** → Add item, adjust priorities
2. **A chapter turns out to be less relevant than expected** → Mark as skipped, note why
3. **A new source appears** (paper, lecture, podcast) → Add to appropriate phase
4. **Lattice analysis reveals a gap** → Surface as "recommended reading" in study plan
5. **Pyri's development raises a question** → "I need to understand X to build Y" → Add targeted reading

---

## 9. Data Stability Strategy

**Problem:** Pyri's code changes weekly. Extraction algorithms will be rewritten. How do we ensure the study progress isn't lost?

**Solution: Three-layer architecture.**

```
LAYER 1: RAW EVENTS (never change)
  └── user_events table: every highlight, mark, chat message,
      session event. Immutable. Append-only.

LAYER 2: STUDY PLAN (changes slowly)
  └── study_plan_items table: what to read, in what order,
      progress status. Changes when user or AI updates the plan.

LAYER 3: DERIVED MODELS (change when algorithms change)
  └── Lattice (Neo4j): computed from raw events by extraction algorithm
  └── Cognitive load history: computed from raw events by Heartbeat algorithm
  └── Gap diagnosis: computed from lattice vs. target comparison
```

**When an algorithm changes:**

| Scenario | What Happens |
|----------|-------------|
| Extraction algorithm improves | Re-run on all raw events → new lattice. Old lattice archived. Study plan unchanged. Raw events unchanged. |
| Heartbeat algorithm improves | Re-run on scroll/mark events → new load history. Marks unchanged. Study plan unchanged. |
| Study plan reprioritized | Update plan items. Raw events unchanged. Lattice unchanged. |
| New book imported | New raw events from reading. Existing data unchanged. Plan may get new items. |
| Database schema migrated | Migration script handles. Raw events preserved. |
| Complete rewrite of reading interface | Raw events + study plan + lattice all persist in DB. New UI reads same data. |

---

## 10. Success Criteria — Monday Feb 10

By Monday morning, Haihao can:

- [ ] Open pyri.app (or localhost:8090) in a browser — data persists
- [ ] See a Study Plan page with the computational cognitive science reading map
- [ ] See Phase 1 items with titles, priorities, and estimated reading times
- [ ] Click "Laws of Thought — Ch 8: Brain Models and Mind Models" → opens in reading interface
- [ ] Read the chapter — content renders correctly
- [ ] Highlight a passage — highlight persists and is logged to `user_events`
- [ ] Press `M` to place a Mark — mark stored with position and surrounding content
- [ ] Open Ask Pyri and ask a question — chat response received
- [ ] Navigate away and return — chat history still there
- [ ] See marks listed (either in session summary or via Heartbeat click)
- [ ] End session — study plan item status updated to "in_progress"
- [ ] Come back next day — all data still there, study plan shows progress

---

## 11. What Peter Needs to Provide (Thursday Meeting)

| Item | Why | Fallback if Unavailable |
|------|-----|------------------------|
| SSH credentials for AWS server | Deploy Docker stack | Use localhost (Section 5.1) |
| Current server specs (RAM, disk, CPU) | Verify can run full stack | If < 4GB: disable MLflow, reduce Neo4j heap |
| Current domain/DNS config for pyri.app | Point to server | Use localhost + plan DNS for later |
| Existing SSL certificates (if any) | HTTPS | Let's Encrypt auto-generation |
| Backup storage (S3 bucket or equivalent) | Database backups | Local backup to server disk initially |
| Current pyri_2025 status | Can we replace or need side-by-side? | Run pyri_2026 on different ports if coexistence needed |

---

## 12. Open Questions

| # | Question | Impact | Blocking? | Resolution Path |
|---|----------|--------|-----------|-----------------|
| 1 | EPUB export format from Readwise — compatible with Pyri's parser? | Book import | No — test Day 2, fallback to PDF | Try it |
| 2 | Study plan UI: new page or sidebar? | UX | No | Start as new page, can move later |
| 3 | Server resources sufficient? | Deployment | **Yes** | Peter meeting Day 1, fallback to localhost |
| 4 | Neo4j initialization on fresh server? | Deployment | No | Self-initializes empty; import existing data via API |
| 5 | Items for non-EPUB content (papers, physical books)? | Study plan completeness | No | Items exist in plan but link to external reading; discuss in Pyri chat |

---

*Pyri — The book stays at the center. The effort stays with the reader.*
