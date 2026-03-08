# Feature 029 – Admin Usage Analytics: Status Report

- Status: Completed
- Date: 2025-08-12

Summary
- Implemented usage analytics endpoint `/api/admin-usage-analytics---` (GET) with filters `period` (6m, 12m, ytd) and `user_type` (new, returning, all).
- Added OpenAPI annotations and fixed OpenAPI processor; spec exposes the endpoint and params.
- Regenerated JS client and wrapper under `s3/assets/js/open-api`.
- Built admin page `s3/admin-usage-analytics.html` using shared partials; renders retention, feature adoption, and journey funnel.
- Created console stub `console/generate_usage_analytics.php` and dev seeder `console/seed_usage_analytics_dev.php`.
- Integrated seeding into `scripts/load-database-data.php` for common periods.

Key Files
- API: `api/admin-usage-analytics---.php`
- OpenAPI: `api/shared/openapi-processor.inc.php` (manual paths + schemas)
- Frontend: `s3/admin-usage-analytics.html`, `s3/partials/admin-navigation.html`
- Console: `console/generate_usage_analytics.php`, `console/seed_usage_analytics_dev.php`
- Data Loader: `scripts/load-database-data.php`
- Migration: `migrations/20250812123000_add_usage_analytics_tables.php`

Verification
- Seeded dev data for 6m, 12m, ytd and user types new/returning.
- Example: GET `/api/admin-usage-analytics---?period=6m&user_type=returning` → 200 with non-empty data.
- JS client regenerated successfully.

Notes
- Rates stored as fractions; converted to percentages in API response.
- Future work: implement real aggregation in `generate_usage_analytics.php`.
