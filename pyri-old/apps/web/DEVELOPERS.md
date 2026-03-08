# Pyri Developer Guide

**For all developers working on Pyri (human and AI)**

This document contains principles and patterns that all developers must follow. Check this before starting any significant work.

---

## Table of Contents

1. [Repository Structure](#repository-structure)
2. [Branching Strategy](#branching-strategy)
3. [LLM Model Selection](#llm-model-selection)
4. [Interface Contracts](#interface-contracts)
5. [Documentation Standards](#documentation-standards)

---

## Repository Structure

### The Rule

> **This repo (`pyri_2025`) is a submodule. The parent directory (`Pyri2025`) has no remote.**

### Directory Layout

```
/Volumes/D_D/dev/Pyri2025/           ← Parent directory (NO GIT REMOTE)
├── pyri_2025/                       ← This repo (has remote: github.com/haihaopyri/pyri_2025)
├── pyri_2025_chat/                  ← Chat microservice repo
├── persona/                         ← Persona service repo
├── docs/                            ← Local documentation (no remote)
└── ...
```

### Critical Rules

1. **Never try to `git push` from the parent directory** - It has no remote configured
2. **Only commit/push from within submodule directories** (`pyri_2025/`, `pyri_2025_chat/`, etc.)
3. **Documentation in `docs/`** stays local unless manually copied to a repo with a remote

### Common Mistake

```bash
# WRONG - will fail with "origin does not appear to be a git repository"
cd /Volumes/D_D/dev/Pyri2025
git add docs/Plans/some-file.md
git commit -m "docs: add plan"
git push origin main  # ❌ FAILS

# CORRECT - work within the submodule
cd /Volumes/D_D/dev/Pyri2025/pyri_2025
git add .
git commit -m "feat: add feature"
git push origin feature/journey-2-phase-0  # ✅ Works
```

### Where to Put Documentation

| Content | Location | Has Remote? |
|---------|----------|-------------|
| Code, migrations, tests | `pyri_2025/` | Yes |
| Implementation plans, ADRs | `pyri_2025/docs/` or local `docs/` | Depends |
| API specs, contracts | `pyri_2025/contracts/` | Yes |
| Local notes, context prompts | `Pyri2025/docs/` | No |

---

## Branching Strategy

### The Rule

> **All work merges to `feature/journey-2-phase-0` for testing before merging to `main`.**

### Branch Structure

```
main                          ← Production-ready code only
  └── feature/journey-2-phase-0    ← Integration branch (all phases merge here)
        ├── feature/journey-2-phase-1a   ← Phase 1A work (Claude Code)
        ├── feature/journey-2-phase-1b   ← Phase 1B work (Codex)
        ├── feature/journey-2-phase-2a   ← Phase 2A work
        └── ...
```

### Workflow

1. **Work in phase branches:** Do your work in the appropriate phase branch (e.g., `phase-1a` for Phase 1A tasks)

2. **Merge to phase-0:** When a phase or significant feature is complete:
   ```bash
   git checkout feature/journey-2-phase-0
   git merge feature/journey-2-phase-1a
   git push origin feature/journey-2-phase-0
   ```

3. **Test in phase-0:** Run full test suite on `phase-0` branch. Both agents (Claude Code and Codex) verify.

4. **Merge to main:** Only after full testing passes:
   ```bash
   git checkout main
   git merge feature/journey-2-phase-0
   git push origin main
   ```

### Why This Matters

- **Isolation:** Work-in-progress doesn't break other developers
- **Integration testing:** `phase-0` is the "staging" branch where all work comes together
- **Quality gate:** Nothing reaches `main` without passing full tests on `phase-0`
- **Collaboration:** Claude Code and Codex can work in parallel on different phase branches

### Branch Naming

| Branch | Purpose |
|--------|---------|
| `main` | Production-ready, fully tested |
| `feature/journey-2-phase-0` | Integration/staging for Journey 2 |
| `feature/journey-2-phase-{N}` | Active development for Phase N |

---

## LLM Model Selection

### The Rule

> **Never hardcode model names based on preference. Always justify with KPI data.**

### Why This Matters

- Different tasks need different model strengths (dialogue vs reasoning vs speed)
- Models change frequently; data-driven selection survives updates
- Provider diversity prevents single-point-of-failure

### How to Select a Model

1. **Identify your task's needs:**
   - Does it need to understand long documents? → prioritize `context_window`
   - Does the user wait for this? → prioritize `speed`, `latency`
   - Does it need natural conversation? → prioritize `dialogue`
   - Does it output JSON? → prioritize `structured_output`
   - Does it need complex reasoning? → prioritize `reasoning`

2. **Consult the lookup table:**
   - `docs/llm-routing/MODEL-LOOKUP-TABLE.md`

3. **Add to config with rationale:**
   ```typescript
   // In config/journey2/journey2.config.ts
   models: {
     myTask: 'model-id',  // KPI: reasoning 95, context 400K
   }
   ```

### Current Assignments (Journey 2)

| Task | Model | KPI Rationale |
|------|-------|---------------|
| ChapterPreRead | Gemini 2.5 Pro | 1M context, comprehension 88 |
| ObjectiveInference | Claude Haiku 4.5 | Speed 150 t/s, simple task |
| TargetDeltaConstruction | GPT-5.2 | Reasoning 95 (highest) |
| ResponseGeneration | Claude Opus 4.5 | Dialogue 98 (critical for UX) |
| LatticeUpdate | GPT-5 nano | Speed 200 t/s, JSON 90 |
| SummaryGeneration | Gemini 2.5 Pro | 1M context, comprehension 88 |

### Key Documents

- `docs/llm-routing/MODEL-LOOKUP-TABLE.md` - Capability scores per model
- `docs/llm-routing/FINAL-kpi-framework.md` - KPI definitions
- `docs/principles/LLM-USAGE-PRINCIPLES.md` - Detailed patterns
- `docs/decisions/ADR-006-capability-driven-llm-routing.md` - Decision record

---

## Interface Contracts

### The Rule

> **Define contracts before implementation. Document in `/contracts/` directory.**

When multiple developers (or modules) need to interact:

1. **Define the interface first** - Types, methods, expected behavior
2. **Document in contracts/** - So all parties can reference
3. **Implement against the contract** - Not against assumptions

### Contract Location

- `pyri_2025/contracts/journey2/` - Journey 2 service interfaces
- `pyri_2025/contracts/shared/` - Cross-journey interfaces

---

## Documentation Standards

### The Rule

> **Document decisions, not just code.**

### What to Document

| Type | Where | When |
|------|-------|------|
| Architectural decisions | `docs/decisions/ADR-*.md` | When choosing between approaches |
| Implementation plans | `docs/Plans/` | Before starting multi-file work |
| Principles | `docs/principles/` | When establishing patterns others should follow |
| API contracts | `pyri_2025/contracts/` | Before implementing interfaces |

### ADR Template

```markdown
# ADR-XXX: Title

**Date:** YYYY-MM-DD
**Status:** Proposed | Accepted | Deprecated
**Deciders:** Who made this decision

## Context
What is the issue?

## Decision
What did we decide?

## Consequences
What are the trade-offs?
```

---

## Adding to This Guide

When you establish a new principle that all developers should follow:

1. Add a section to this file
2. Create detailed docs in `docs/principles/` if needed
3. Update Linear ticket templates if it affects task workflow
4. Notify other developers (comment on relevant Linear tickets)
