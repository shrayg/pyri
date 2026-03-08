# Scripts Organization

This document describes the reorganized script structure for better maintenance and clarity.

## Directory Structure

### `/console/` - Production Console Scripts
Scripts that are called via `exec()` from the API or used for production maintenance:
- `parse_books.php` - Book parsing and processing
- `generate_book_embeddings.php` - Vector embedding generation
- `generate_note_embeddings.php` - Note embedding generation  
- `pkg-queue-worker.php` - **PKG background job processor**
- `generate_ai_performance_metrics.php` - AI metrics generation
- `generate_usage_analytics.php` - Usage analytics generation
- `cleanup_author_duplicates.php` - Author data cleanup
- `cleanup_duplicates.php` - General duplicate cleanup
- `seed_ai_performance_metrics_dev.php` - Dev metrics seeding
- `seed_usage_analytics_dev.php` - Dev analytics seeding

### `/scripts/` - One-time Setup & Maintenance Scripts
Scripts for setup, deployment, and one-time maintenance tasks:
- `load-database-data.php` - Database initialization and data loading
- `generate-js-client.js` - API client generation
- `analyze-drawio-diagram.php` - Diagram analysis utility
- `neuron_ai_upgrade_analysis.md` - Documentation files
- `neuron_ai_upgrade_opportunities_analysis.md` - Documentation files

### `/cron/` - Cron Job Scripts
Scripts designed to be run via cron jobs:
- `pkg-processing.sh` - **PKG background processing cron job** (runs every 5 minutes)

### `/temp-dev-scripts/` - Development & Testing Scripts
Temporary scripts for development, debugging, and testing:
- `test_*.php` - Various test scripts
- `debug_*.php` - Debug and diagnostic scripts
- `simulate_*.php` - Simulation scripts
- `cleanup_pkg_test_data.php` - Test data cleanup
- `create_additional_concepts.php` - Development utilities
- `create_sample_concepts.php` - Development utilities
- `update_pkg_icons.php` - Development utilities
- `explain_vector_vs_regex_intent.php` - Documentation script

## Cron Jobs

The following cron jobs are automatically configured in the Docker environment:

- **PKG Processing**: `*/5 * * * * /var/www/html/cron/pkg-processing.sh`
  - Runs every 5 minutes
  - Processes up to 20 PKG integration jobs per run
  - Logs to `/var/log/cron-pkg-processing.log`

## Usage Guidelines

1. **API-called scripts**: Place in `/console/`
2. **Setup/deployment scripts**: Place in `/scripts/`
3. **Cron job scripts**: Place in `/cron/` (with proper logging)
4. **Temporary/test scripts**: Place in `/temp-dev-scripts/`

## Logging

All cron jobs include comprehensive logging with timestamps to `/var/log/cron-*.log` files.