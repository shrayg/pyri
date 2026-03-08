# Step 1: Create Monorepo Structure

## Objective

Create the new `pyri/` monorepo directory structure and move the dspy AI service into `apps/ai/`. This step establishes the foundation without breaking any existing functionality.

---

## Context (For Codex)

We are consolidating 4 separate repositories into 1 monorepo with 2 services:
- `apps/web/` - The PHP web application (current pyri_2025)
- `apps/ai/` - The Python AI service (current services/dspy)

This step ONLY creates the structure and moves the AI service. The web app stays in place for now.

---

## Current State

```
/Volumes/D_D/dev/Pyri_Claude/
├── pyri_2025/                    # Main PHP app (1459 files)
│   ├── services/
│   │   └── dspy/                 # AI service (30 Python files) ← MOVE THIS
│   ├── api/
│   ├── components/
│   ├── s3/
│   └── ...
├── pyri_2025_chat/               # Node.js (WILL DEPRECATE - not in this step)
├── persona/                      # Python (WILL REPURPOSE - not in this step)
└── gutendex-docker/              # (WILL DEPRECATE - not in this step)
```

---

## Target State (After This Step)

```
/Volumes/D_D/dev/Pyri_Claude/
├── pyri/                         # NEW MONOREPO
│   ├── apps/
│   │   └── ai/                   # Moved from pyri_2025/services/dspy
│   │       ├── app/
│   │       │   ├── main.py
│   │       │   ├── config.py
│   │       │   ├── schemas.py
│   │       │   └── modules/
│   │       ├── tests/
│   │       ├── requirements.txt
│   │       ├── Dockerfile
│   │       └── .env
│   ├── docker-compose.yml        # NEW - AI service only for now
│   ├── .env                      # NEW - consolidated env file
│   └── README.md                 # NEW - monorepo documentation
├── pyri_2025/                    # UNCHANGED (web app stays here for now)
├── pyri_2025_chat/               # UNCHANGED
├── persona/                      # UNCHANGED
└── gutendex-docker/              # UNCHANGED
```

---

## Files to Create

### 1. Create directory structure

```bash
mkdir -p /Volumes/D_D/dev/Pyri_Claude/pyri/apps
```

### 2. Copy dspy service to new location

**IMPORTANT:** Use `cp -r` not `mv` - we want to preserve the original until verification is complete.

```bash
cp -r /Volumes/D_D/dev/Pyri_Claude/pyri_2025/services/dspy /Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai
```

### 3. Create consolidated .env file

Create `/Volumes/D_D/dev/Pyri_Claude/pyri/.env` with this content:

```env
# Pyri Monorepo Environment Configuration
# This file contains ALL environment variables for both services

# ============================================
# LLM API Keys (Required)
# ============================================
ANTHROPIC_API_KEY=your_anthropic_key_here
OPENAI_API_KEY=your_openai_key_here
GOOGLE_API_KEY=your_google_key_here

# ============================================
# AI Service Configuration (apps/ai)
# ============================================
DSPY_HOST=0.0.0.0
DSPY_PORT=8001
DSPY_DEBUG=false

# MLflow Configuration
MLFLOW_TRACKING_URI=http://mlflow:5001
MLFLOW_EXPERIMENT=pyri-journey2
MLFLOW_ENABLED=true

# Redis Configuration
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_DB=0

# Model Overrides
LATTICE_MODEL=claude-haiku-4-5-20251001

# ============================================
# Analytics (Shared)
# ============================================
POSTHOG_API_KEY=your_posthog_key_here
POSTHOG_HOST=https://us.i.posthog.com

# ============================================
# Web Service Configuration (apps/web) - FOR FUTURE STEP
# ============================================
# DB_HOST=mysql
# DB_PORT=3306
# DB_NAME=pyri
# DB_USER=root
# DB_PASSWORD=pyri_root_pw
```

### 4. Create docker-compose.yml

Create `/Volumes/D_D/dev/Pyri_Claude/pyri/docker-compose.yml`:

```yaml
# Pyri Monorepo - Docker Compose
#
# This compose file runs the AI service from the monorepo.
# The web service will be added in a future step.
#
# Usage:
#   docker compose up -d ai        # Start AI service
#   docker compose logs -f ai      # View logs
#   docker compose down            # Stop all

services:
  # AI Service (Python/FastAPI)
  # Handles: LLM orchestration, Journey 2 modules, objective inference
  ai:
    build:
      context: ./apps/ai
      dockerfile: Dockerfile
    container_name: pyri-ai
    ports:
      - "8001:8001"
    env_file:
      - .env
    environment:
      - DSPY_HOST=0.0.0.0
      - DSPY_PORT=8001
    volumes:
      - ./apps/ai:/app
    healthcheck:
      test: ["CMD", "curl", "-f", "http://localhost:8001/health"]
      interval: 30s
      timeout: 10s
      retries: 3
      start_period: 30s
    restart: unless-stopped
    networks:
      - pyri_network

  # Redis (for caching/queues)
  redis:
    image: redis:7-alpine
    container_name: pyri-redis-mono
    ports:
      - "6382:6379"
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 10s
      timeout: 5s
      retries: 3
    restart: unless-stopped
    networks:
      - pyri_network

networks:
  pyri_network:
    external: true
    # If network doesn't exist, create it first with:
    # docker network create pyri_network
```

### 5. Create README.md

Create `/Volumes/D_D/dev/Pyri_Claude/pyri/README.md`:

```markdown
# Pyri Monorepo

Pyri is an AI-powered reading companion that helps users develop mental models.

## Architecture

This monorepo contains two services:

| Service | Location | Technology | Purpose |
|---------|----------|------------|---------|
| **Web** | `apps/web/` | PHP 8 + MySQL | Frontend, REST API, user management |
| **AI** | `apps/ai/` | Python + FastAPI | LLM orchestration, Journey 2, Lattice |

## Quick Start

```bash
# Start AI service
docker compose up -d ai

# Check health
curl http://localhost:8001/health

# View logs
docker compose logs -f ai
```

## Environment

All environment variables are in `.env` at the repo root. Never commit API keys.

## Development

See individual service READMEs:
- [AI Service](apps/ai/README.md)
- [Web Service](apps/web/README.md) (coming in future step)
```

---

## Exact Commands to Execute

Run these commands in order:

```bash
# 1. Create monorepo structure
mkdir -p /Volumes/D_D/dev/Pyri_Claude/pyri/apps

# 2. Copy AI service (preserve original)
cp -r /Volumes/D_D/dev/Pyri_Claude/pyri_2025/services/dspy /Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai

# 3. Create .env file (use the content from section 3 above)
# Use your preferred editor or cat with heredoc

# 4. Create docker-compose.yml (use the content from section 4 above)

# 5. Create README.md (use the content from section 5 above)

# 6. Verify structure
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri/
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai/
```

---

## Success Criteria

After completing this step, verify:

- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/` directory exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai/app/main.py` exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai/app/modules/` directory has 10 Python files
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/.env` exists with API keys
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/docker-compose.yml` exists
- [ ] `/Volumes/D_D/dev/Pyri_Claude/pyri/README.md` exists
- [ ] Original `pyri_2025/services/dspy/` is still intact (we copied, not moved)

---

## Self-Test Commands (For Codex)

Run these commands and report the output:

```bash
echo "=== Verify monorepo structure ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri/

echo "=== Verify AI service files ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai/app/

echo "=== Verify modules copied ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri/apps/ai/app/modules/

echo "=== Verify .env has API keys ==="
grep -c "API_KEY" /Volumes/D_D/dev/Pyri_Claude/pyri/.env

echo "=== Verify docker-compose.yml ==="
cat /Volumes/D_D/dev/Pyri_Claude/pyri/docker-compose.yml | head -20

echo "=== Verify original dspy still exists ==="
ls -la /Volumes/D_D/dev/Pyri_Claude/pyri_2025/services/dspy/app/
```

---

## Do NOT (In This Step)

- Do NOT delete or modify `pyri_2025/` - it must remain functional
- Do NOT move the web app yet - that's Step 2
- Do NOT modify `pyri_2025_chat/` or `persona/` - those are later steps
- Do NOT start Docker containers yet - that's the verification step
- Do NOT initialize git in the new `pyri/` directory - that's Step 2

---

## After Completion

Report back with:
1. Output of all self-test commands
2. Any errors encountered
3. Confirmation: "Step 1 complete, ready for architect verification"

The Master Architect (Claude Code) will then:
1. Pull/verify the changes
2. Test Docker startup
3. Approve or request fixes
