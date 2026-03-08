# Pyri Old — Local setup and running

Get the **pyri_2026** stack running on your machine (Windows/Mac/Linux).

---

## 1. Prerequisites

- **Docker Desktop** installed and **running** (Docker daemon must be up).
- **Git** (already used to clone into `pyri-old`).
- **API keys** for LLM providers (Anthropic, OpenAI, Google) — see `.env` below.

---

## 2. Environment file

A `.env` file has been created from `.env.example` in the repo root. Edit it and add real values:

- `ANTHROPIC_API_KEY` — required for AI/Journey 2.
- `OPENAI_API_KEY` — used for embeddings and some models.
- `GOOGLE_API_KEY` — optional, for some models.

Leave other values as-is for local dev unless you know you need to change them. **Never commit `.env`.**

---

## 3. One-time: Docker network

Compose expects an external network named `pyri_network`. Create it once:

```bash
docker network create pyri_network
```

If it already exists, the command will say so and you can ignore.

---

## 4. Start the stack

From the **pyri-old** directory (repo root):

```bash
docker compose -f docker-compose.yml -f docker-compose.claude.yml up -d
```

This starts:

- **Web** (PHP/Apache) → http://localhost:8090  
- **AI** (FastAPI) → http://localhost:8003  
- **MySQL** → localhost:3309  
- **PostgreSQL** (pgvector) → localhost:5433  
- **Neo4j** → 7476 (HTTP), 7689 (Bolt)  
- **Redis** → localhost:6381  
- **MLflow** → http://localhost:5003  

First run can take a few minutes while images build and DBs initialize.

---

## 5. Verify

- **Web:** open http://localhost:8090 in a browser.
- **AI health:**  
  `curl http://localhost:8003/health`  
  (README says 8001; from your host use **8003** for Claude stack.)

Test auth bypass (see DEVELOPERS.md):

```bash
curl -s "http://localhost:8090/api/library---?action=list" \
  -H "Authorization: Bearer test-jwt-token-for-puppeteer" \
  -H "User-Agent: Puppeteer"
```

---

## 6. Stop the stack

```bash
docker compose -f docker-compose.yml -f docker-compose.claude.yml down
```

Use `down -v` only if you want to remove volumes (database data).

---

## 7. Files you added

If you added the **Pyri dev key pair** (e.g. from `00-Pyri-dev-key-pair.zip`) for **SSH to the EC2 server**, that’s for **deploying** to AWS, not for running the app locally:

- **SSH:** `ssh -i /path/to/your.pem ubuntu@3.134.113.255` (port 22).
- **On the server:** clone repos, install nginx/apache2, run `docker compose up -d` in the right dirs, use the same Docker network, and point Apache/Nginx at the app (e.g. proxy to port 8080 and socket.io to 3005). See the Apache config from Peter/Boris for `pyri.app` and domain/SSL.

Local setup above is independent of that; you can run pyri-old entirely on your machine without the EC2 key.
