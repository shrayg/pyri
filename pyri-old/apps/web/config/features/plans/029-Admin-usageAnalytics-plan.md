# Plan: 029 - Admin Usage Analytics

## Goal
Implement the Admin Usage Analytics dashboard using the static model `s3/static-model/admin-usage-analytics.html`, backed by flat reporting tables and a read-only API endpoint with GET filters for period and user type (new vs returning). Reuse shared partials for the profile menu and admin sidebar. Provide OpenAPI annotations and regenerate the JS client. Include a console script stub for future aggregation and a dev seeder for demo/test data.

## Scope
- Backend:
  - New flat reporting tables (no heavy compute in endpoint)
  - Endpoint: `/api/admin-usage-analytics---` (GET)
  - Filters: `period` and `user_type`
  - OpenAPI annotations + codegen
  - Console stub for offline computation (cron-ready)
  - Dev seeder for sample rows
- Frontend:
  - New page: `s3/admin-usage-analytics.html` using partials
  - Ajax calls to the endpoint with filters
  - Render Cohort Retention, Feature Adoption, Journey Completion

## API Contract
- Path: `/api/admin-usage-analytics---`
- Method: GET
- Query params:
  - `period`: enum { `6m`, `12m`, `ytd` } (default: `6m`)
  - `user_type`: enum { `new`, `returning`, `all` } (default: `returning`)
- Response (shape):
```json
{
  "success": true,
  "data": {
    "retention": [
      { "cohort": "May 2025", "users": 1245, "weeks": { "w1": 100, "w2": 87, "w3": 76, "w4": 68, "w8": 51, "w12": 0 } }
    ],
    "feature_adoption": [
      { "feature": "Read", "tag": "Core", "used_count": 24872, "adoption_percent": 98.3, "trend_percent": 4.2 }
    ],
    "journey_completion": {
      "user_type": "returning",
      "stages": [
        { "order": 1, "stage": "Onboarding", "rate_percent": 100, "users": 5432 }
      ]
    }
  }
}
```

## Database (Flat Tables)
- `usage_cohort_retention_periods`
  - period VARCHAR(10) NOT NULL  -- 6m|12m|ytd
  - cohort_month CHAR(7) NOT NULL -- YYYY-MM
  - users INT NOT NULL
  - week_1 DECIMAL(5,4) NULL
  - week_2 DECIMAL(5,4) NULL
  - week_3 DECIMAL(5,4) NULL
  - week_4 DECIMAL(5,4) NULL
  - week_8 DECIMAL(5,4) NULL
  - week_12 DECIMAL(5,4) NULL
  - created_at DATETIME NOT NULL

- `usage_feature_adoption_periods`
  - period VARCHAR(10) NOT NULL
  - feature VARCHAR(64) NOT NULL  -- Read|Reflect|Write
  - tag VARCHAR(24) NULL          -- Core|Premium
  - used_count INT NOT NULL
  - adoption_rate DECIMAL(6,4) NULL  -- 0..1
  - trend_change DECIMAL(6,4) NULL   -- +/- as fraction
  - created_at DATETIME NOT NULL

- `usage_journey_completion_periods`
  - period VARCHAR(10) NOT NULL
  - user_type VARCHAR(16) NOT NULL  -- new|returning|all
  - stage_order INT NOT NULL
  - stage VARCHAR(64) NOT NULL
  - completion_rate DECIMAL(6,4) NULL  -- 0..1
  - users_count INT NULL
  - created_at DATETIME NOT NULL

Note: Store rates as fractions; convert to percentages in API.

## Console Scripts
- Stub: `console/generate_usage_analytics.php` (no-op placeholder with CLI args: --period, --user-type, --verbose, --force)
- Dev Seeder: `console/seed_usage_analytics_dev.php` (insert sample rows for 6m, 12m, ytd and user types new/returning)

## Frontend
- Create `s3/admin-usage-analytics.html` using partials:
  - Sidebar container: `#sidebar-navigation-container` (loads `admin-navigation.html`)
  - Profile menu container: `#profile-menu-container`
- UI controls:
  - Period select: 6m, 12m, ytd
  - New vs Returning toggle (or buttons)
- Data rendering:
  - Cohort retention table (progress bars per week)
  - Feature adoption cards
  - Journey completion funnel (stages in descending width)

## OpenAPI & Codegen
- Add annotations to the endpoint including query params and tag
- Verify `/api/openapi-spec` shows the path and params
- Run `node scripts/generate-js-client.js`

## Acceptance Criteria
- Endpoint returns structured data from flat tables for chosen period and user type
- Page loads, partials render, and makes Ajax call to endpoint
- UI displays non-empty metrics with seeded data
- OpenAPI documents endpoint with both filters
- Console stub present; dev seeder available

## Out of Scope
- Real aggregation logic (to be implemented later in the generator script)
- Advanced charts beyond static progress bars
