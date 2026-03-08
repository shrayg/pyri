# Chat Agent E2E Test Results (Codex)
Date: 2026-01-29
Environment: Codex (Web 8091, AI 8004)

## Summary Table

| Test | Query | Expected Tool | Actual Tool | Expected Layer | Actual Layer | Status |
|------|-------|---------------|-------------|----------------|--------------|--------|
| TC1 | What does the book say about neurons? | vector_search | vector_search | pattern | pattern | PASS |
| TC2 | Search online for the latest AI research news | web_search | web_search | pattern | pattern | PASS |
| TC3 | What do I know about thermodynamics? | lattice_search | lattice_search | pattern | pattern | PASS (with error message) |
| TC4 | Hello, how are you today? | none | none | embedding | embedding | PASS |
| TC5 | How does Bennett describe the earliest organisms? | vector_search | vector_search | embedding | llm | FAIL (layer mismatch) |
| TC6 | Compare what the book says about reward systems with current neuroscience research online | multi-tool or llm fallback | vector_search | multi-tool or llm | pattern | FAIL (tooling + layer) |

## Issues Found

1. **Lattice search returns technical error message (TC3)**
   - Response text: "I'm getting a technical error when trying to access your knowledge graph"
   - Tooling still reports `lattice_search`, but user-facing error indicates KG lookup failure.

2. **Routing layer mismatch for ambiguous query (TC5)**
   - Expected embedding-layer routing, but `routing.layer_used` reported `llm`.
   - Tools used were correct (`vector_search`), but layer does not match spec.

3. **Multi-tool query does not trigger web search (TC6)**
   - Expected multi-tool (`vector_search` + `web_search`) or `llm` fallback.
   - Actual routing: `pattern` with only `vector_search`.
   - Response explicitly refused external comparison despite query requesting online research.

## Notes

- TC2 response indicates redirection to book-focused scope, but still shows `tools_used: [web_search]`.
- All tests executed via browser UI with localStorage auth bypass.

## Screenshots

- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc1-response-2026-01-29T13-25-58-078Z.png`
- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc2-response-2026-01-29T13-26-27-602Z.png`
- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc3-response-2026-01-29T13-26-56-721Z.png`
- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc4-response-2026-01-29T13-27-36-063Z.png`
- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc5-response-2026-01-29T13-28-08-964Z.png`
- `apps/web/docs/tests/results/codex-chat-agent/codex-chat-tc6-response-2026-01-29T13-28-41-650Z.png`
