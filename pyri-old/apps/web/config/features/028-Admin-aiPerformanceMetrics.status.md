# Admin AI Performance Metrics - Implementation Status

## Feature Overview
Implements the Admin AI Performance Metrics dashboard as specified in `028-Admin-aiPerformanceMetrics.md`, using the static model `s3/static-model/admin-AI-performance-metrics.html`. Data is fetched via Ajax from a dedicated endpoint with GET period filtering, and the UI reuses shared partials for sidebar and profile menu. The “Training Need Signals” section is intentionally omitted for this phase.

## Database Implementation ✅ COMPLETED

### Flat Reporting Tables (via Phinx)
- `ai_metrics_summary_periods`: period summary with satisfaction_rate, response_accuracy, avg_response_time_ms, user_corrections_rate, plus delta_* fields and created_at
- `ai_domain_performance_periods`: per-domain score per period
- `ai_confidence_distribution_periods`: confidence bucket counts per period
- `ai_feedback_highlights`: positive/negative highlights with score_percent, domain, occurred_on

Migration file: `migrations/20250812120000_add_ai_performance_metrics_tables.php`

### Test Data Seeding
- Console dev seeder: `console/seed_ai_performance_metrics_dev.php` inserts sample rows for periods 7d, 30d, 90d, ytd
- Integrated into entrypoint loader: `scripts/load-database-data.php` now calls the console seeder after `db-test-data.sql` when test data is loaded (or forced)

## Backend API Implementation ✅ COMPLETED

### Endpoint
- File: `api/admin-ai-performance-metrics---.php`
- Method: GET
- Params: `period` (enum: 7d, 30d, 90d, ytd; default 7d)
- Behavior: Reads from flat tables only; no heavy computation
- Output normalization: Fractional rates converted to percentages (0–100) for summary, deltas, domain scores, and feedback

### OpenAPI
- Annotations added to the endpoint for tag, summary, and `period` parameter
- Spec served at `/api/openapi-spec` includes the admin metrics path
- JS client regenerated via `node scripts/generate-js-client.js`; wrapper available at `s3/assets/js/open-api/pyri-api-client.js`

## Frontend Implementation ✅ COMPLETED

- Page: `s3/admin-ai-performance-metrics.html`
- Uses partials: `s3/partials/admin-navigation.html` (admin sidebar), `profile-menu` loader
- Period filter select triggers Ajax reload
- Renders:
  - Accuracy cards with deltas (badges, text)
  - Domain performance list
  - Confidence distribution list
  - Feedback highlights (positive/negative)
- Training Need Signals omitted as requested

## Partials & Navigation ✅ COMPLETED

- New admin sidebar partial: `s3/partials/admin-navigation.html`
- Loader update: `s3/assets/js/sidebar-navigation.js` loads admin partial for `/admin-*` pages

## Testing & Verification ✅ COMPLETED (Dev)

- Migrations run successfully for development
- Seeder populated tables; endpoint returns non-empty data for `period=7d`
- Endpoint values verified as normalized percentages
- Page loads and finds containers; `window.pyriAPI` available

## Known Issues / Follow-ups

- Real aggregation logic not implemented (stub only): `console/generate_ai_performance_metrics.php`
- Broader admin pages should adopt `admin-navigation.html` consistently
- Consider adding more detailed OpenAPI schemas for response payload
- Add Playwright tests for the admin metrics page rendering and period switching

## Next Steps
1. Implement real compute/upsert logic in `console/generate_ai_performance_metrics.php`
2. Add E2E tests for `/admin-ai-performance-metrics` with seeded data
3. Expand admin navigation to other admin pages and ensure active-state highlighting
4. Add caching headers if needed for the endpoint
