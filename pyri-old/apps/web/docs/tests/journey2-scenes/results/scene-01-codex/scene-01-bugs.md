## Scene 1 Bugs (Codex)

### Bug 1
- Step: 4 (Objectives tab)
- Expected: 2–4 personalized objectives populated on first session load.
- Actual: "No reading objectives yet" shown with Generate/Create/Complete Session buttons.
- Evidence: scene-01-step-04-objectives.png
- Console errors (if any): Refused to set unsafe header "User-Agent" (repeated)

### Bug 2
- Step: 6 (Knowledge Graph)
- Expected: Knowledge Graph accessible from the reading interface UI.
- Actual: No visible UI entry point found; had to navigate directly to /knowledge-graph.html.
- Evidence: scene-01-step-05-chat.png (no graph control visible)
- Console errors (if any): none specific

### Bug 3
- Step: 3/5 (General)
- Expected: No console errors.
- Actual: Console shows repeated "Refused to set unsafe header \"User-Agent\"" and a 404 resource error.
- Evidence: captured via Playwright console logs.
- Console errors (if any): Refused to set unsafe header "User-Agent"; Failed to load resource: 404
