# Pyri Monorepo

Pyri is an AI-powered reading companion that helps users develop mental models.

## Architecture

This monorepo contains two services:

| Service | Location | Technology | Purpose |
|---------|----------|------------|---------|
| **Web** | `apps/web/` | PHP 8 + MySQL | Frontend, REST API, user management |
| **AI** | `apps/ai/` | Python + FastAPI | LLM orchestration, Journey 2, Lattice |

## Getting Started

**Important:** Read [DEVELOPERS.md](DEVELOPERS.md) for Docker setup and port assignments.

### Quick Start

1. Copy environment file:
   ```bash
   cp .env.example .env
   # Edit .env with your API keys
   ```

2. Start services (Claude Code):
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d
   ```

   Or for Codex:
   ```bash
   docker compose -f docker-compose.yml -f docker-compose.codex.yml up -d
   ```

3. Verify:
   ```bash
   curl http://localhost:8001/health  # AI service
   curl http://localhost:8090/        # Web (Claude) or 8091 (Codex)
   ```

## Documentation

- [DEVELOPERS.md](DEVELOPERS.md) - Docker setup, port assignments, environment config
- [apps/ai/README.md](apps/ai/README.md) - AI service documentation
- [apps/web/CLAUDE.md](apps/web/CLAUDE.md) - Web service documentation (from legacy pyri_2025)

## Environment

All environment variables are in `.env` at the repo root. Never commit API keys.
