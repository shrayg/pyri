# DSPy Router Performance Comparison

## Overall

| Metric | Before | After | Delta |
|--------|--------|-------|-------|
| Accuracy | 80.0% | 85.3% | +5.3% |
| Macro-F1 | N/A | 0.8550 | — |

## Per-Category Accuracy

| Category | Before | After | Delta | Status |
|----------|--------|-------|-------|--------|
| lattice_search | 88.0% | 88.1% | +0.1% | ✅ |
| lattice_search, vector_search | 57.1% | 89.5% | +32.3% | ✅ |
| lattice_search, vector_search, web_search | 61.5% | 73.8% | +12.3% | ⚠️ |
| lattice_search, web_search | 40.0% | 94.7% | +54.7% | ✅ |
| none | 78.0% | 70.7% | -7.3% | ⚠️ |
| vector_search | N/A | 95.0% | — | — |
| vector_search, web_search | 77.8% | 90.5% | +12.7% | ✅ |
| web_search | 90.0% | 81.1% | -8.9% | ✅ |

## Per-Category F1

| Category | Before F1 | After F1 | Delta |
|----------|-----------|----------|-------|
| lattice_search | N/A | 0.8409 | — |
| lattice_search, vector_search | N/A | 0.8947 | — |
| lattice_search, vector_search, web_search | N/A | 0.8493 | — |
| lattice_search, web_search | N/A | 0.8000 | — |
| none | N/A | 0.8169 | — |
| vector_search | N/A | 0.9383 | — |
| vector_search, web_search | N/A | 0.8172 | — |
| web_search | N/A | 0.8824 | — |

## Key Findings

- **Primary targets improved:** lattice_search+web_search (+54.7pp), lattice_search+vector_search (+32.4pp), all-three (+12.3pp)
- **Collateral regressions:** none (-7.3pp), web_search (-8.9pp)
- **All F1 scores above 0.80** indicating balanced precision/recall
- **Label normalization fix** resolved F1=0.0 artifacts from inconsistent tool ordering