# Scene 1 Test Execution — Codex (Updated)

## Git Setup
Repository: git@github.com:haihaopyri/pyri_2025.git
Branch: feature/journey-2-phase-0

Pull latest:
```bash
cd /Volumes/D_D/dev/Pyri2025/pyri_2025
git fetch origin
git checkout feature/journey-2-phase-0
git pull origin feature/journey-2-phase-0
```

## Your Task
Execute Scene 1 (Session Start) using the spec at:
`docs/tests/journey2-scenes/scene-01-session-start.md`

## CRITICAL RULES
1. **MUST USE BROWSER (Playwright MCP)** — no curl/API validation.
2. **DO NOT STOP ON BUGS** — document + screenshot + continue all 6 steps.
3. **SAVE ALL ARTIFACTS** to `docs/tests/journey2-scenes/results/scene-01-codex/`.

## Environment
- Pyri App: http://localhost:8080
- Auth: After navigating to base URL, set localStorage and then **refresh**.
  - `localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');`
  - `localStorage.setItem('user_id', '1');`

## Steps Summary (Browser Only)
1. Navigate to `http://localhost:8080/library` → Screenshot
2. Click **A Brief History of Intelligence** → Screenshot
3. Wait for session to be ready (spinner gone + content visible) → Screenshot
4. Click **Objectives** tab → Screenshot + copy objective text
5. Check chat welcome message → Screenshot + copy message text
6. Open **Knowledge Graph** → Screenshot

## Deliverables
Save under `docs/tests/journey2-scenes/results/scene-01-codex/`:
- `scene-01-step-01-library.png`
- `scene-01-step-02-book-selected.png`
- `scene-01-step-03-session-ready.png`
- `scene-01-step-04-objectives.png`
- `scene-01-step-05-chat.png`
- `scene-01-step-06-knowledge-graph.png`
- `scene-01-objectives.txt` (exact objective text)
- `scene-01-welcome-message.txt` (exact welcome message)
- `scene-01-result.json` (include a `timestamp` field)
- `scene-01-bugs.md`

### Bug Log Template (`scene-01-bugs.md`)
```
## Scene 1 Bugs (Codex)

### Bug 1
- Step:
- Expected:
- Actual:
- Evidence: (screenshot name)
- Console errors (if any):
```

## After Completion
```bash
cd /Volumes/D_D/dev/Pyri2025/pyri_2025
git add docs/tests/journey2-scenes/results/scene-01-codex/
git commit -m "test(scene-01): Codex execution results"
git push origin feature/journey-2-phase-0
```

Then notify the user so Claude Code can review.
