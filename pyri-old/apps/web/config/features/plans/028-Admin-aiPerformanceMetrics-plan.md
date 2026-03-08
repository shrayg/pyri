# 028 - Admin AI Performance Metrics - Implementation Plan

Goal: Build an admin page to monitor AI performance metrics using the provided static model, powered by a flat-table data model populated by a scheduled script. Endpoint exposes data via GET with period filter and OpenAPI annotations. Use generated API client to fetch data. Leave out the Training Need Signals.

Scope
- Frontend page: `s3/admin-ai-performance-metrics.html`
  - Use reusable partials: sidebar navigation and profile menu
  - Render sections: Accuracy Statistics, Performance by Domain, Confidence Score Distribution, Feedback Highlights
  - Period filter via GET (`period`: 7d | 30d | 90d | ytd)
  - Use generated JS client (pyriAPI) with fallback to fetch
- Backend API: `api/admin-ai-performance-metrics---.php`
  - GET only with CORS preflight
  - Reads from flat tables only (no computation)
  - OpenAPI annotations for path and query params
- Database (Phinx migration)
  - Flat tables populated by console script:
    - `ai_metrics_summary_periods`
    - `ai_domain_performance_periods`
    - `ai_confidence_distribution_periods`
    - `ai_feedback_highlights`
- Console script stub: `console/generate_ai_performance_metrics.php`
  - CLI: `--period`, `--force`, `--verbose`
  - No logic; outlines insertion into the flat tables
- OpenAPI + Client
  - Endpoint annotated for OpenAPI
  - Run `scripts/generate-js-client.js` to ensure `pyriAPI` client exists under `s3/assets/js/open-api/`

Data Model (Flat tables)
- ai_metrics_summary_periods
  - id, period (varchar), satisfaction_rate (DECIMAL 5,2), response_accuracy (DECIMAL 5,2), avg_response_time_ms (DECIMAL 8,2), user_corrections_rate (DECIMAL 5,2)
  - delta_satisfaction (DECIMAL 5,2), delta_accuracy (DECIMAL 5,2), delta_response_time_ms (DECIMAL 8,2), delta_corrections_rate (DECIMAL 5,2), created_at
- ai_domain_performance_periods
  - id, period (varchar), domain (varchar 100), score (DECIMAL 5,2), created_at
- ai_confidence_distribution_periods
  - id, period (varchar), bucket_label (varchar 50), count (int), created_at
- ai_feedback_highlights
  - id, period (varchar), type (ENUM positive|negative), score_percent (DECIMAL 5,2), text (TEXT), domain (varchar 100), occurred_on (DATE), created_at

API Response (example)
{
  "success": true,
  "data": {
    "accuracy_stats": {
      "satisfaction_rate": 92.4,
      "response_accuracy": 87.6,
      "avg_response_time_sec": 1.6,
      "user_corrections_rate": 12.4,
      "deltas": { "satisfaction": 2.1, "accuracy": 1.4, "response_time_sec": -0.3, "corrections": -1.8 }
    },
    "domain_performance": [{"domain":"Psychology","score":95.2}],
    "confidence_distribution": [{"bucket":"0.9–1.0","count":120}],
    "feedback_highlights": {
      "positive": [{"score_percent":98,"text":"…","domain":"Psychology","date":"2025-05-10"}],
      "negative": [{"issue_percent":23,"text":"…","domain":"Computer Science","date":"2025-05-10"}]
    }
  }
}

Frontend Tasks
- Build HTML page using partials (`/partials/admin-navigation.html`, `/partials/profile-menu.html`)
  - Create the admin-navigation partial based on the static model
  - Update all admin pages to use the new partial
- Include `/s3/assets/js/open-api/pyri-api-client.js` if available
- Implement JS to:
  - Read selected period
  - Call `pyriAPI.get('/admin-ai-performance-metrics---', { period })` (fallback to fetch)
  - Populate metrics cards, lists, and placeholder chart areas
- Omit the Training Need Signals section

Acceptance Criteria
- Visiting `/admin-ai-performance-metrics` renders the page with partials loaded
- Period selector triggers GET and updates UI
- Endpoint returns JSON from flat tables, no calculation performed
- Migration creates tables; console stub exists
- OpenAPI spec includes endpoint, and JS client is generated (file present)

Rollout
- Run migrations
- Add test data for development purposes 
- Optionally schedule console script via cron (outside scope)
- Re-run JS codegen after endpoint is added
