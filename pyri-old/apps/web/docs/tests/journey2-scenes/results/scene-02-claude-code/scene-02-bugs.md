# Scene 2 Bug Report

## Bug Fixed During Test

### BUG-001: LatticeEvolutionStep Pydantic Validation Error

**Severity**: Blocker (prevented session preparation from completing)

**Error Message**:
```
DSPy service error: Analytical read section failed: 4 validation errors for LatticeEvolutionStep
new_nodes_created.0
  Input should be a valid string [type=string_type, input_value={'node_id': 'rosey-proble...}, input_type=dict]
```

**Root Cause**:
The `LatticeEvolutionStep` Pydantic model in `apps/ai/app/schemas.py` defines `new_nodes_created` as `List[str]`. However, the LLM (Claude Opus 4.5) was returning dict objects with fields like `{node_id, name, ...}` instead of simple string names.

**File**: `apps/ai/app/modules/analytical_read_module.py`

**Fix Applied**:
```python
# Before (line 463):
new_nodes_created=evolution_data.get("new_nodes_created", []),

# After (lines 456-472):
raw_new_nodes = evolution_data.get("new_nodes_created", [])
new_nodes_created = []
for node in raw_new_nodes:
    if isinstance(node, str):
        new_nodes_created.append(node)
    elif isinstance(node, dict):
        # Extract name from dict (handles LLM returning {node_id, name, ...})
        name = node.get("name") or node.get("node_id") or node.get("canonical_name") or str(node)
        new_nodes_created.append(name)
    else:
        new_nodes_created.append(str(node))
```

**Verification**: After fix, all 7 sections processed successfully.

---

## Minor Issues (Non-Blocking)

### MINOR-001: Socket Authentication Error

**Message**: `No JWT token available for socket authentication`

**Files**:
- `assets/js/socket-client.js:94`
- `assets/js/reading-interface-modules/ThoughtCaptureManager.js:48`

**Impact**: Non-blocking. Socket is used for real-time features (thought capture). Core Journey 2 functionality (session start, prepare, shadow graph) works without it.

**Recommendation**: Consider graceful degradation or lazy socket initialization after user authentication confirmed.
