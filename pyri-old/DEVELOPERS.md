# Pyri Monorepo - Developer Guide

## Architecture

Two services in one repo:
- `apps/web/` - PHP web application
- `apps/ai/` - Python AI service (FastAPI + DSPy modules)

## Docker Environment Setup

This codebase supports multiple AI agents (Claude Code, Codex) working simultaneously with **completely isolated containers**.

### Port Assignments (pyri_2026)

**CRITICAL: No shared services between agents. Each has separate containers and ports.**

| Service      | Claude | Codex |
|--------------|--------|-------|
| Web          | 8090   | 8091  |
| MySQL        | 3309   | 3310  |
| AI/DSPy      | 8003   | 8004  |
| Redis        | 6381   | 6382  |
| MLflow       | 5003   | 5004  |
| Chat         | 3007   | 3008  |
| Xdebug       | 9006   | 9004  |
| ChromeDriver | 9517   | 9518  |

### Container Names

| Service | Claude | Codex |
|---------|--------|-------|
| Web     | `pyri_web_2026_claude` | `pyri_web_2026_codex` |
| MySQL   | `pyri_mysql_2026_claude` | `pyri_mysql_2026_codex` |
| AI      | `pyri_ai_2026_claude` | `pyri_ai_2026_codex` |
| Redis   | `pyri_redis_2026_claude` | `pyri_redis_2026_codex` |
| MLflow  | `pyri_mlflow_2026_claude` | `pyri_mlflow_2026_codex` |

### Running Services

**Claude Code:**
```bash
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d
```

**Codex:**
```bash
docker compose -f docker-compose.yml -f docker-compose.codex.yml up -d
```

### URLs

**Claude Code:**
| Service | URL/Connection |
|---------|----------------|
| Web     | http://localhost:8090 |
| AI      | http://localhost:8003 |
| MySQL   | `mysql -h localhost -P 3309 -u root -ppyri_root_pw pyri` |
| Redis   | `redis-cli -p 6381` |
| MLflow  | http://localhost:5003 |

**Codex:**
| Service | URL/Connection |
|---------|----------------|
| Web     | http://localhost:8091 |
| AI      | http://localhost:8004 |
| MySQL   | `mysql -h localhost -P 3310 -u root -ppyri_root_pw pyri` |
| Redis   | `redis-cli -p 6382` |
| MLflow  | http://localhost:5004 |

## Isolation Testing

After any Docker configuration changes, run the isolation test:

```bash
./scripts/test-isolation.sh
```

This verifies:
- All containers exist with correct names
- All ports are accessible
- MySQL databases are isolated (data in one doesn't appear in other)
- Redis instances are isolated
- No shared containers

## Legacy Port Reference (pyri_2025)

Do not reuse these ports - they're for the legacy codebase:

| Service | Claude | Codex |
|---------|--------|-------|
| Web     | 8080   | 8081  |
| MySQL   | 3307   | 3308  |
| AI/DSPy | 8001   | 8002  |
| Redis   | 6379   | 6380  |
| MLflow  | 5001   | 5002  |

## Environment Variables

1. Copy the example file:
   ```bash
   cp .env.example .env
   ```

2. Edit `.env` with real API keys

**Never commit `.env` - it contains secrets.**

## Test Authentication

For local development, use the test user bypass:

```bash
# Claude (port 8090)
curl -s "http://localhost:8090/api/library---?action=list" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer"

# Codex (port 8091)
curl -s "http://localhost:8091/api/library---?action=list" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer"
```

Or set localStorage in browser:
```javascript
localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
localStorage.setItem('user_id', '1');
```

## The Consolidation Rule

> "If it calls an LLM or touches the graph, it goes in `apps/ai/`.
> Everything else goes in `apps/web/`.
> No exceptions, no new services without CFO approval."
