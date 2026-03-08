# Preread Bugs Found During Debugging (2026-01-30)

## Context
Debugging session where the Adlerian preread appeared not to start after resetting the lattice to empty and loading "A Brief History of Intelligence" (book_id=25). Investigation revealed the preread WAS running, but concurrent duplicate calls caused corruption and confusion.

## Bug 1: Frontend calls prepare on resumed in-progress session

**File:** `apps/web/s3/assets/js/reading-interface-modular.js:219`

**Problem:** When the page reloads, `initSession()` returns `resumed=true` because `getActiveSession()` finds the existing session in `preparing` status. However, the frontend guard at line 219 checks:
```js
if (initResult.resumed && this.journey2Session.isPrepared()) {
    // skip prepare
}
```
`isPrepared()` checks `this.chapterPreread !== null`, which is always `null` on a fresh page load (client-side state is lost on reload). So the guard fails and a **second** `prepare` call fires against the same session.

**Impact:** Two concurrent PHP processes both run the full Adlerian pipeline (inspectional + 7 analytical sections with Opus), doubling API costs and causing data corruption.

**Fix:** Check the server-returned session status, not just client-side state. If `status === 'preparing'` or `status === 'ready'`, skip the prepare call. For `preparing`, poll for progress instead.

---

## Bug 2: Backend guard clause bypassed by concurrent prepare call

**File:** `apps/web/components/journey2/SessionService.php:541-555`

**Problem:** The guard in `prepareSessionAdlerianWithProgress()` checks if `preread_phase` is `inspectional_running` or `analytical_running` and returns early. However:
1. There's no database-level locking (no `SELECT ... FOR UPDATE`), so both concurrent calls can read the state before either updates it.
2. Even when the guard works, the frontend doesn't distinguish a "already in progress" response from a normal prepare response. The second call's `prepare` fetch stays pending until the PHP process times out or completes, while the guard already returned.

Actually looking more closely: the guard DOES return early with `'message' => 'Pre-read already in progress'`. But the issue is that **both requests arrive nearly simultaneously**. The first request sets `preread_phase = inspectional_running` at line 565, and the second request reads the DB a few milliseconds later. Without a transaction lock, the second request may read the old `not_started` phase and proceed past the guard.

**Impact:** Two full Adlerian pipelines run in parallel on the same session, causing interleaved section processing and corrupted progress tracking.

**Fix:** Use `SELECT ... FOR UPDATE` with a transaction to atomically check-and-set the preread phase. Return early with a distinct response if already running.

---

## Bug 3: Concurrent pipelines corrupt sections_completed counter

**File:** `apps/web/components/journey2/SessionService.php:650-651`

**Problem:** Both concurrent prepare pipelines call `updateSectionProgress()` with their own section numbers. Pipeline A processes sections 1,2,3,4,5,6,7 sequentially. Pipeline B also processes sections 1,2,3,4,5,6,7. They interleave writes to `sections_completed`:
- Pipeline A writes `sections_completed=3`
- Pipeline B writes `sections_completed=6` (it's faster on a different set)
- Pipeline A writes `sections_completed=4` (overwrites B's progress)

The DB showed `sections_completed` going from 6 back to 4 during the debugging session.

**Impact:** Progress tracking is unreliable. The `sections_completed` value oscillates instead of monotonically increasing.

**Fix:** This is a consequence of Bug 2. Preventing concurrent prepare calls eliminates this issue. Additionally, could use `UPDATE ... SET sections_completed = GREATEST(sections_completed, :completed)` as a defensive measure.

---

## Bug 4 (Minor): AI service RuntimeWarning

**Observed in AI logs:**
```
/app/app/main.py:249: RuntimeWarning: coroutine 'StreamWriter.drain' was never awaited
```
Not causing failures but indicates an unawaited coroutine in the AI service streaming code.

---

## Reproduction Steps
1. Reset lattice to empty
2. Navigate to reading-interface for any book
3. While preread is running (spinner visible), reload the page
4. Observe: two inspectional reads fire, two sets of analytical sections process, sections_completed oscillates

## Fix Priority
- Bug 1 (frontend guard) + Bug 2 (backend guard) together prevent Bug 3
- Fix both for defense in depth
