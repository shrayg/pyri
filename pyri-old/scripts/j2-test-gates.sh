#!/usr/bin/env bash
#
# j2-test-gates.sh — Outcome-verified gate runner for Journey 2 testing
#
# Usage:
#   ./scripts/j2-test-gates.sh [--user USER_ID] preflight                    # GATE-0, GATE-1
#   ./scripts/j2-test-gates.sh [--user USER_ID] post-preread <SESSION_ID>    # GATE-2, GATE-3, GATE-4, GATE-5, GATE-5B
#   ./scripts/j2-test-gates.sh [--user USER_ID] post-highlights <SESSION_ID> # GATE-6A, GATE-6, GATE-6B
#   ./scripts/j2-test-gates.sh [--user USER_ID] final <SESSION_ID>           # GATE-7, GATE-8, GATE-9
#
# Options:
#   --user USER_ID   User ID to test (default: 12 = Dr. Wolf)
#
# Each invocation prints PASS/FAIL/WARNING for each relevant gate.
# Exits with non-zero if any FAIL occurs.
#
# Designed to catch the exact class of bug where data never reaches Neo4j
# despite API calls returning 200.

set -euo pipefail

# --- Parse --user flag ---
USER_ID=12  # Default: Dr. Wolf
while [[ "${1:-}" == --* ]]; do
    case "$1" in
        --user)
            USER_ID="$2"
            shift 2
            ;;
        *)
            echo "Unknown option: $1"
            exit 1
            ;;
    esac
done

# --- Configuration ---
AI_URL="http://localhost:8003"
WEB_URL="http://localhost:8090"
MYSQL_CONTAINER="pyri_mysql_2026_claude"
AI_CONTAINER="pyri_ai_2026_claude"
MYSQL_CMD="docker exec ${MYSQL_CONTAINER} mysql -u root -ppyri_root_pw pyri -N"
BASELINE_FILE="/tmp/lattice-baseline-u${USER_ID}.json"
POST_PREREAD_FILE="/tmp/lattice-post-preread-u${USER_ID}.json"
AUTH_HEADER="Authorization: Bearer test-jwt-token-for-puppeteer"
UA_HEADER="User-Agent: Puppeteer"

# --- State ---
FAILURES=0
WARNINGS=0

# --- Helpers ---
pass() { echo "  PASS: $1"; }
fail() { echo "  FAIL: $1"; FAILURES=$((FAILURES + 1)); }
warn() { echo "  WARNING: $1"; WARNINGS=$((WARNINGS + 1)); }
stop() { echo "  STOP: $1 — halting test."; FAILURES=$((FAILURES + 1)); }
header() { echo ""; echo "=== $1 ==="; }

mysql_query() {
    ${MYSQL_CMD} -e "$1" 2>/dev/null
}

# --- GATE-0: Environment Health ---
gate_0() {
    header "GATE-0: Environment Health"

    # Check Neo4j connection via AI health endpoint
    local health
    health=$(curl -sf "${AI_URL}/lattice/health" 2>/dev/null) || {
        stop "AI service unreachable at ${AI_URL}/lattice/health"
        return 1
    }

    local neo4j_connected
    neo4j_connected=$(echo "$health" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('neo4j_connected', False))" 2>/dev/null)

    if [ "$neo4j_connected" = "True" ]; then
        pass "Neo4j connected"
    else
        stop "Neo4j not connected — do not proceed"
        return 1
    fi

    # Check Web API reachable (400 is fine — means API is up but needs params)
    local web_status
    web_status=$(curl -s -o /dev/null -w "%{http_code}" "${WEB_URL}/api/journey2/session?action=status" \
        -H "$AUTH_HEADER" -H "$UA_HEADER" 2>/dev/null) || web_status="000"

    if [ "$web_status" != "000" ]; then
        pass "Web API reachable (HTTP ${web_status})"
    else
        stop "Web API unreachable at ${WEB_URL}"
        return 1
    fi
}

# --- GATE-1: Baseline Lattice Snapshot ---
gate_1() {
    header "GATE-1: Baseline Lattice Snapshot"

    local lattice
    lattice=$(curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" 2>/dev/null) || {
        stop "Cannot query lattice API"
        return 1
    }

    python3 -c "
import sys, json

data = json.loads('''${lattice}'''.replace(\"'''\", ''))
" 2>/dev/null || true

    # Use a temp file approach to avoid shell quoting issues
    local lattice_file="/tmp/lattice-raw-response.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        stop "Cannot query lattice API"
        return 1
    }

    python3 << PYEOF
import json, sys

with open("/tmp/lattice-raw-response.json") as f:
    d = json.load(f)

nodes = d.get("nodes", [])
node_count = len(nodes)
node_ids = [n.get("uuid", n.get("id", "unknown")) for n in nodes]

print(f"  BASELINE: {node_count} nodes")

with open("${BASELINE_FILE}", "w") as f:
    json.dump({"node_count": node_count, "node_ids": node_ids}, f)

print(f"  Baseline saved to ${BASELINE_FILE}")

if node_count == 0:
    print("  WARNING: Zero nodes in baseline — lattice may be empty")
    sys.exit(0)
else:
    print(f"  PASS: Baseline recorded ({node_count} nodes)")
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        fail "Could not parse lattice response"
        return 1
    fi
}

# --- GATE-2: Session Created ---
gate_2() {
    local session_id="$1"
    header "GATE-2: Session Created"

    local result
    result=$(mysql_query "SELECT id, status, preread_phase FROM journey2_sessions WHERE user_id=${USER_ID} ORDER BY created_at DESC LIMIT 1;") || {
        fail "Cannot query journey2_sessions"
        return 0
    }

    if [ -z "$result" ]; then
        fail "No Journey 2 session found for user 1"
        return 0
    fi

    local db_id db_status db_phase
    db_id=$(echo "$result" | awk '{print $1}')
    db_status=$(echo "$result" | awk '{print $2}')
    db_phase=$(echo "$result" | awk '{print $3}')

    echo "  Session ID: ${db_id}"
    echo "  Status: ${db_status}"
    echo "  Pre-read phase: ${db_phase}"

    if [ "$db_status" = "initializing" ]; then
        warn "Session still at 'initializing' — may need more time or Bug #3 regression"
    else
        pass "Session exists with status '${db_status}'"
    fi
}

# --- GATE-3: Pre-Read Completes ---
gate_3() {
    local session_id="$1"
    header "GATE-3: Pre-Read Completes"

    local result
    result=$(mysql_query "SELECT preread_phase, JSON_LENGTH(JSON_EXTRACT(target_delta, '\$.target_concepts')) as target_count FROM journey2_sessions WHERE id='${session_id}';") || {
        fail "Cannot query session ${session_id}"
        return 0
    }

    if [ -z "$result" ]; then
        fail "Session ${session_id} not found"
        return 0
    fi

    local phase target_count
    phase=$(echo "$result" | awk '{print $1}')
    target_count=$(echo "$result" | awk '{print $2}')

    echo "  Pre-read phase: ${phase}"
    echo "  Target concepts: ${target_count}"

    if [ "$phase" = "complete" ]; then
        pass "Pre-read phase is complete"
    else
        fail "Pre-read phase is '${phase}', expected 'complete'"
    fi

    if [ -n "$target_count" ] && [ "$target_count" != "NULL" ] && [ "$target_count" -gt 0 ] 2>/dev/null; then
        pass "Target concepts: ${target_count}"
    else
        fail "Zero or NULL target concepts — pre-read did not produce targets"
    fi
}

# --- GATE-4: Shadow Targets Written to Neo4j ---
gate_4() {
    local session_id="$1"
    header "GATE-4: Shadow Targets Written to Neo4j"

    local shadow_file="/tmp/shadow-graph-response.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/shadow-graph?session_id=${session_id}&status=active" \
        > "$shadow_file" 2>/dev/null || {
        fail "Cannot query shadow graph API"
        return 0
    }

    python3 << PYEOF
import json, sys

with open("/tmp/shadow-graph-response.json") as f:
    d = json.load(f)

targets = d.get("targets", [])
count = len(targets)
print(f"  Shadow targets in Neo4j: {count}")

if count == 0:
    print("  FAIL: Zero shadow targets in Neo4j — pre-read computed targets but never wrote them")
    sys.exit(1)
else:
    print(f"  PASS: {count} shadow targets written to Neo4j")
    for t in targets[:3]:
        name = t.get("display_name", t.get("name", "?"))
        alpha = t.get("confidence_alpha", "?")
        evidence = t.get("evidence_weight", "?")
        print(f"    - {name} (alpha={alpha}, evidence={evidence})")
    if count > 3:
        print(f"    ... ({count} total)")
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        fail "Zero shadow targets — this was the exact bug the original test missed"
        return 0
    fi
}

# --- GATE-5: Pipeline Wrote Nodes to Neo4j (Post-Pre-Read) ---
gate_5() {
    local session_id="$1"
    local retry="${2:-false}"
    header "GATE-5: Pipeline Wrote Nodes to Neo4j (Post-Pre-Read)"

    if [ ! -f "$BASELINE_FILE" ]; then
        fail "Baseline file not found — run 'preflight' first"
        return 0
    fi

    local lattice_file="/tmp/lattice-current.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        fail "Cannot query lattice API"
        return 0
    }

    python3 << PYEOF
import json, sys

with open("/tmp/lattice-current.json") as f:
    d = json.load(f)

with open("${BASELINE_FILE}") as f:
    baseline = json.load(f)

current = len(d.get("nodes", []))
baseline_count = baseline["node_count"]
delta = current - baseline_count

print(f"  Post-pre-read: {current} nodes (baseline: {baseline_count}, delta: +{delta})")

if delta == 0:
    print("  WARNING: Zero new nodes after pre-read — Stage 6 PERSIST may have been skipped")
    print("  Check AI logs: docker logs pyri_ai_2026_claude 2>&1 | grep -i 'stage 6\\|persist\\|skipped'")
    sys.exit(1)
else:
    print(f"  PASS: {delta} new nodes written during pre-read")

# Save for next comparison
with open("${POST_PREREAD_FILE}", "w") as f:
    json.dump({"node_count": current}, f)

print("  Post-pre-read snapshot saved")
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        if [ "$retry" = "false" ]; then
            echo "  Retrying in 60 seconds (pre-read pipeline may still be running)..."
            sleep 60
            gate_5 "$session_id" "true"
        else
            fail "Zero new nodes after pre-read (even after 60s retry) — STOP"
        fi
    fi
}

# --- GATE-5B: Check AI Logs for Silent Failures ---
gate_5b() {
    header "GATE-5B: Check AI Logs for Silent Failures"

    local log_errors
    log_errors=$(docker logs "$AI_CONTAINER" 2>&1 | tail -200 | grep -iE "Stage 6 PERSIST SKIPPED|lattice_db is None|Bayesian update FAILED|Highlight trigger FAILED" | head -10) || true

    if [ -z "$log_errors" ]; then
        pass "No silent persist/failure patterns in AI logs"
    else
        fail "Silent failure patterns found in AI logs:"
        echo "$log_errors" | while IFS= read -r line; do
            echo "    $line"
        done
    fi

    # Also check for general errors (informational)
    local error_count
    error_count=$(docker logs "$AI_CONTAINER" 2>&1 | tail -200 | grep -ciE "error|fail" || echo "0")
    echo "  Info: ${error_count} error/fail mentions in last 200 log lines"
}

# --- GATE-6A: Mid-Session Neo4j Health Check ---
gate_6a() {
    header "GATE-6A: Mid-Session Neo4j Health Check"

    local health
    health=$(curl -sf "${AI_URL}/lattice/health" 2>/dev/null) || {
        stop "AI service unreachable — Neo4j may have dropped"
        echo "  Recovery: docker restart ${AI_CONTAINER} && sleep 30 && re-run this gate"
        return 1
    }

    local neo4j_connected
    neo4j_connected=$(echo "$health" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('neo4j_connected', False))" 2>/dev/null)

    if [ "$neo4j_connected" = "True" ]; then
        pass "Neo4j still connected mid-session"
    else
        stop "Neo4j disconnected mid-session — highlights will silently fail"
        echo "  Recovery: docker restart ${AI_CONTAINER} && sleep 30 && re-run this gate"
        return 1
    fi
}

# --- GATE-6: Highlights Triggered Lattice Updates ---
gate_6() {
    local session_id="$1"
    header "GATE-6: Highlights Triggered Lattice Updates"

    if [ ! -f "$POST_PREREAD_FILE" ]; then
        warn "Post-pre-read file not found — cannot compute highlight delta"
        return 0
    fi

    local lattice_file="/tmp/lattice-current.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        fail "Cannot query lattice API"
        return 0
    }

    python3 << PYEOF
import json, sys

with open("/tmp/lattice-current.json") as f:
    d = json.load(f)

with open("${POST_PREREAD_FILE}") as f:
    preread = json.load(f)

current = len(d.get("nodes", []))
preread_count = preread["node_count"]
delta = current - preread_count

print(f"  Post-highlights: {current} nodes (post-preread: {preread_count}, delta from highlights: +{delta})")

if delta == 0:
    print("  WARNING: Zero new nodes from highlights — Bayesian update may not be persisting")
    print("  (Some highlights update existing nodes rather than creating new ones, so 0 new nodes")
    print("   is acceptable IF property values changed. Check GATE-6B for session attribution.)")
else:
    print(f"  PASS: {delta} new nodes from highlight Bayesian updates")
PYEOF
}

# --- GATE-6B: Session Wrote Nodes (Source Session ID Check) ---
gate_6b() {
    local session_id="$1"
    header "GATE-6B: Session Wrote Nodes (source_session_id check)"

    local lattice_file="/tmp/lattice-current.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        fail "Cannot query lattice API"
        return 0
    }

    python3 << PYEOF
import json, sys

session_id = "${session_id}".strip()

with open("/tmp/lattice-current.json") as f:
    d = json.load(f)

nodes = d.get("nodes", [])
total = len(nodes)
nodes_from_session = 0
nodes_with_evidence = 0

for n in nodes:
    if n.get("source_session_id") == session_id:
        nodes_from_session += 1
    if n.get("evidence_weight", 0.1) > 0.1:
        nodes_with_evidence += 1

print(f"  Nodes from this session (source_session_id={session_id}): {nodes_from_session}/{total}")
print(f"  Nodes with evidence_weight > 0.1: {nodes_with_evidence}/{total}")

if nodes_from_session > 0:
    print(f"  PASS: Session produced {nodes_from_session} nodes with matching source_session_id")
else:
    print(f"  FAIL: Zero nodes have source_session_id={session_id}")
    print("  Highlights did not create/update nodes for this session")
    sys.exit(1)
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        fail "Zero nodes from this session"
    fi
}

# --- GATE-7: KG Page Shows Session Impact ---
gate_7() {
    local session_id="$1"
    header "GATE-7: KG Page Shows Session Impact"

    if [ ! -f "$BASELINE_FILE" ]; then
        fail "Baseline file not found — run 'preflight' first"
        return 0
    fi

    local lattice_file="/tmp/lattice-current.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        fail "Cannot query lattice API"
        return 0
    }

    python3 << PYEOF
import json, sys

session_id = "${session_id}".strip()

with open("/tmp/lattice-current.json") as f:
    d = json.load(f)

with open("${BASELINE_FILE}") as f:
    baseline = json.load(f)

nodes = d.get("nodes", [])
final = len(nodes)
baseline_count = baseline["node_count"]
delta = final - baseline_count

session_nodes = [n for n in nodes if n.get("source_session_id") == session_id]
nodes_with_evidence = [n for n in session_nodes if n.get("evidence_weight", 0.1) > 0.1]

print(f"  Node count: {final} (baseline: {baseline_count}, delta: +{delta})")
print(f"  Session nodes: {len(session_nodes)}")
print(f"  Session nodes with evidence: {len(nodes_with_evidence)}")

failed = False

if delta <= 0:
    print("  FAIL: Node count unchanged — graph did not grow")
    failed = True
else:
    print(f"  PASS: Graph grew by {delta} nodes")

if len(session_nodes) == 0:
    print("  FAIL: No nodes attributed to this session")
    failed = True
else:
    print(f"  PASS: {len(session_nodes)} nodes attributed to this session")
    # Show expected concepts for Dr. Wolf to search
    print("  Expected concepts for Dr. Wolf to find on KG page:")
    for n in session_nodes[:5]:
        name = n.get("display_name", n.get("name", "?"))
        ev = n.get("evidence_weight", "?")
        alpha = n.get("confidence_alpha", "?")
        print(f"    - \"{name}\" (evidence={ev}, alpha={alpha})")
    if len(session_nodes) > 5:
        print(f"    ... ({len(session_nodes)} total)")

if failed:
    sys.exit(1)
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        fail "KG does not show session impact"
    fi
}

# --- GATE-8: Final Lattice Comparison ---
gate_8() {
    local session_id="$1"
    header "GATE-8: Final Lattice Comparison"

    if [ ! -f "$BASELINE_FILE" ]; then
        fail "Baseline file not found — run 'preflight' first"
        return 0
    fi

    local lattice_file="/tmp/lattice-final.json"
    curl -sf "${AI_URL}/lattice/users/${USER_ID}/lattice" > "$lattice_file" 2>/dev/null || {
        fail "Cannot query lattice API"
        return 0
    }

    python3 << PYEOF
import json, sys

with open("/tmp/lattice-final.json") as f:
    d = json.load(f)

with open("${BASELINE_FILE}") as f:
    baseline = json.load(f)

final = len(d.get("nodes", []))
baseline_count = baseline["node_count"]
delta = final - baseline_count

print("  === FINAL LATTICE COMPARISON ===")
print(f"  Baseline:  {baseline_count} nodes")
print(f"  Final:     {final} nodes")
print(f"  Delta:     +{delta} nodes")
print()

if delta == 0:
    print("  CRITICAL FAIL: ZERO new nodes written during entire session")
    print("  This is the exact bug from Feb 15 retest — investigate immediately")
    sys.exit(1)
elif delta < 5:
    print(f"  WARNING: Only {delta} new nodes — expected 10-20 from pre-read + highlights")
else:
    print(f"  PASS: {delta} new nodes created during session")
PYEOF

    local py_exit=$?
    if [ $py_exit -ne 0 ]; then
        fail "Zero new nodes — critical failure"
    fi
}

# --- GATE-9: No Silent Failures in Logs ---
gate_9() {
    header "GATE-9: No Silent Failures in Logs"

    local specific_failures
    specific_failures=$(docker logs "$AI_CONTAINER" 2>&1 | grep -iE "Stage 6 PERSIST SKIPPED|lattice_db is None|Bayesian update FAILED|Highlight trigger FAILED" | head -10) || true

    if [ -z "$specific_failures" ]; then
        pass "Zero matches for specific failure patterns"
    else
        fail "Silent failure patterns found in AI logs:"
        echo "$specific_failures" | while IFS= read -r line; do
            echo "    $line"
        done
    fi

    # Count total errors for reference
    local total_errors
    total_errors=$(docker logs "$AI_CONTAINER" 2>&1 | grep -ciE "error|fail" || echo "0")
    echo "  Info: ${total_errors} total error/fail mentions in AI logs"
}

# --- Phase Runners ---
run_preflight() {
    echo "========================================"
    echo " PREFLIGHT GATES (before session starts)"
    echo " User ID: ${USER_ID}"
    echo "========================================"

    gate_0 || return 1
    gate_1 || return 1

    echo ""
    echo "--- Preflight Summary ---"
    echo "Failures: ${FAILURES}"
    echo "Warnings: ${WARNINGS}"

    if [ $FAILURES -gt 0 ]; then
        echo "STOP: ${FAILURES} failure(s) — do not proceed with test"
        return 1
    else
        echo "All preflight gates passed. Proceed with test."
    fi
}

run_post_preread() {
    local session_id="$1"
    echo "============================================="
    echo " POST-PREREAD GATES (after steps 1-8)"
    echo " Session: ${session_id}"
    echo "============================================="

    gate_2 "$session_id"
    gate_3 "$session_id"
    gate_4 "$session_id"
    gate_5 "$session_id"
    gate_5b

    echo ""
    echo "--- Post-PreRead Summary ---"
    echo "Failures: ${FAILURES}"
    echo "Warnings: ${WARNINGS}"

    if [ $FAILURES -gt 0 ]; then
        echo "STOP: ${FAILURES} failure(s) — investigate before continuing to highlights"
        return 1
    else
        echo "All post-preread gates passed. Proceed to highlights phase."
    fi
}

run_post_highlights() {
    local session_id="$1"
    echo "============================================="
    echo " POST-HIGHLIGHTS GATES (after steps 9-20)"
    echo " Session: ${session_id}"
    echo "============================================="

    gate_6a || return 1
    gate_6 "$session_id"
    gate_6b "$session_id"

    echo ""
    echo "--- Post-Highlights Summary ---"
    echo "Failures: ${FAILURES}"
    echo "Warnings: ${WARNINGS}"

    if [ $FAILURES -gt 0 ]; then
        echo "${FAILURES} failure(s) — review before proceeding to KG visit"
        return 1
    else
        echo "All post-highlights gates passed. Proceed to KG visit."
    fi
}

run_final() {
    local session_id="$1"
    echo "============================================="
    echo " FINAL GATES (after step 24)"
    echo " Session: ${session_id}"
    echo "============================================="

    gate_7 "$session_id"
    gate_8 "$session_id"
    gate_9

    echo ""
    echo "========================================"
    echo " FINAL TEST SUMMARY"
    echo "========================================"
    echo "Failures: ${FAILURES}"
    echo "Warnings: ${WARNINGS}"

    if [ $FAILURES -gt 0 ]; then
        echo ""
        echo "TEST FAILED: ${FAILURES} gate failure(s)"
        echo "The session did NOT produce verified end-to-end data flow."
        return 1
    else
        echo ""
        echo "TEST PASSED: All gates passed with ${WARNINGS} warning(s)"
        echo "Data flowed end-to-end: Pre-read -> Neo4j -> Highlights -> Lattice updates -> KG display"
    fi
}

# --- Main ---
usage() {
    echo "Usage: $0 [--user USER_ID] <phase> [session_id]"
    echo ""
    echo "Options:"
    echo "  --user USER_ID   User ID to test (default: 12 = Dr. Wolf)"
    echo ""
    echo "Phases:"
    echo "  preflight                    Run GATE-0 and GATE-1 (environment health + baseline)"
    echo "  post-preread <SESSION_ID>    Run GATE-2 through GATE-5B (session + pre-read verification)"
    echo "  post-highlights <SESSION_ID> Run GATE-6A, GATE-6, GATE-6B (highlight/lattice updates)"
    echo "  final <SESSION_ID>           Run GATE-7, GATE-8, GATE-9 (KG impact + final comparison)"
    echo ""
    echo "Examples:"
    echo "  $0 preflight                                        # Dr. Wolf (user 12)"
    echo "  $0 --user 1 preflight                               # Original test user"
    echo "  $0 post-preread j2-20260215-xxxx"
    echo "  $0 final j2-20260215-xxxx"
}

if [ $# -lt 1 ]; then
    usage
    exit 1
fi

PHASE="$1"
SESSION_ID="${2:-}"

case "$PHASE" in
    preflight)
        run_preflight
        ;;
    post-preread)
        if [ -z "$SESSION_ID" ]; then
            echo "Error: post-preread requires a session ID"
            usage
            exit 1
        fi
        run_post_preread "$SESSION_ID"
        ;;
    post-highlights)
        if [ -z "$SESSION_ID" ]; then
            echo "Error: post-highlights requires a session ID"
            usage
            exit 1
        fi
        run_post_highlights "$SESSION_ID"
        ;;
    final)
        if [ -z "$SESSION_ID" ]; then
            echo "Error: final requires a session ID"
            usage
            exit 1
        fi
        run_final "$SESSION_ID"
        ;;
    *)
        echo "Error: Unknown phase '${PHASE}'"
        usage
        exit 1
        ;;
esac

exit $FAILURES
