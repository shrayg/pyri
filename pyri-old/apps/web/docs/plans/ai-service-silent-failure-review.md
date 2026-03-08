# AI Service Silent Failure Analysis

**Date**: 2026-02-16
**Scope**: PHP→Python LLM call chain (DSPyClient, LatticeClient, main.py, lattice_router.py)
**Reviewer**: Architect agent (automated code review)

## CRITICAL Patterns (11)

| # | File:Line | Pattern | Impact |
|---|-----------|---------|--------|
| 1 | DSPyClient.php:289 | `json_decode()` without `json_last_error()` check | Malformed JSON silently becomes empty array |
| 2 | LatticeClient.php:326 | Same `json_decode()` pattern as DSPyClient | Same impact |
| 3 | DSPyClient.php:291-306 | HTTP 2xx assumed valid without checking response structure | Python `{"error": {...}}` treated as success |
| 4 | LatticeClient.php:328-331 | Same HTTP response assumption | Same impact |
| 5 | main.py:621-623 | `bayesian_update()` continues with `lattice_db=None` | Graph writes silently skipped, HTTP 200 returned |
| 6 | main.py:717-718 | `analytical_read()` continues with `lattice_db=None` | Same: silent data loss |
| 7 | main.py:753-756 | `analytical_read_section()` continues with `lattice_db=None` | Same |
| 8 | main.py:814-816 | `adlerian_preread()` continues with `lattice_db=None` | Same |
| 9 | main.py:364-369 | Generic exception wrapping destroys stack traces | Debugging impossible — all errors become "Operation failed: ..." |
| 10 | main.py:388-393 | Same generic wrapping (13 endpoints total) | Same |
| 11 | main.py:410-415 | Same pattern repeated | Same |

## HIGH Patterns (8)

| # | File:Line | Pattern | Impact |
|---|-----------|---------|--------|
| 1 | DSPyClient.php:308 | `return $decoded ?? []` — null becomes empty array | Callers receive empty array instead of error |
| 2 | LatticeClient.php:333 | Same `$decoded ?? []` pattern | Same |
| 3 | main.py:316-321 | Health check swallows Neo4j reconnection errors | No visibility into why connections fail |
| 4 | main.py:171-174 | Redis startup failure logged but service continues | Service starts in degraded state |
| 5 | main.py:183-185 | Neo4j startup failure logged but service continues | Same degraded state |
| 6 | lattice_router.py:237-242 | TARGETS relationship silently skipped with `pass` | Unimplemented feature silently ignored |
| 7 | lattice_router.py:110+ | All endpoints return HTTP 500 for any error | Client errors (400/404) indistinguishable from server crashes |
| 8 | lattice_router.py:147+ | Same 500-for-everything pattern (13 endpoints) | Same |

## Recommendations (Priority Order)

### 1. Fail Fast on Neo4j Unavailability (30 min)
```python
# In all 4 endpoints that continue with lattice_db=None
if neo4j_driver is None:
    raise HTTPException(status_code=503, detail="Knowledge graph database unavailable")
```

### 2. Add JSON Decode Validation in PHP Clients (1 hour)
```php
$decoded = json_decode($response, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    throw new \Exception("Failed to decode JSON: " . json_last_error_msg());
}
```

### 3. Add Response Structure Validation (2 hours)
Check for `{"error": ...}` in response before returning success.

### 4. Differentiate HTTP Status Codes in Python (2 hours)
```python
except ValueError as e:
    raise HTTPException(status_code=400, detail=str(e))
except KeyError as e:
    raise HTTPException(status_code=404, detail=f"Not found: {e}")
except Exception as e:
    raise HTTPException(status_code=500, detail=str(e))
```

## Root Cause

Both PHP and Python layers assume happy path by default:
- PHP: "If HTTP response arrives, decode it and return whatever we get"
- Python: "If exception happens, wrap in HTTPException(500) and move on"

Neither validates success conditions beyond HTTP status code.
