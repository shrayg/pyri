# Pyri - Read Deeper, Think Clearer

## Development Setup

1. **Start the development environment**
   ```bash
   docker compose up -d
   ```

2. **Access the application**
   - Frontend: http://localhost/
   - API Documentation: http://localhost/s3/assets/openAPI/

The development environment automatically runs migrations and loads test data.

## Environment Configuration

Configure environments using `.env.development`, `.env.production`, or `.env.test` files:

```bash
APP_ENV=development
APP_DEBUG=true
DB_HOST=mysql
DB_PORT=3306
DB_NAME=pyri
DB_USER=root
DB_PASSWORD=pyri_root_pw
```

## Database Commands

```bash
# Run migrations
vendor/bin/phinx migrate

# Load data (with test data in development)
php scripts/load-database-data.php

# Create new migration
vendor/bin/phinx create MigrationName
```

## Production Deployment

1. **Create production environment file**
   ```bash
   cp .env.development .env.production
   # Update with production database credentials
   ```

2. **Deploy**
   ```bash
   APP_ENV=production docker compose up -d
   ```

## ⚠️ PRODUCTION DEPLOYMENT WARNING

**Before deploying to production**, ensure all development parameters are removed:

1. **Reading Speed Throttling** (`/s3/assets/js/reading-interface.js`):
   - Remove the `* 10` multiplier from line ~4517
   - Remove dev warning comments at top of file
   - Revert console log message to remove "(DEV 10x)" indicator

2. **Search for any other dev-only code**:
   - Look for comments containing "DEV", "DEVELOPMENT", "TESTING"
   - Check for hardcoded test values or bypassed security measures
   - Verify all debug logging is appropriate for production

## Ready Pages

### Core Pages
- **Landing Page**: https://pyri.app/
- **Home (New User)**: https://pyri.app/home-new-user
- **Home (App User)**: https://pyri.app/home-app-user

### Reading & Library
- **Library**: https://pyri.app/library

### Writing & Research
- **Research Creator**: https://pyri.app/research-creator

### Settings & Profile
- **User Profile Preferences**: https://pyri.app/settings-user-profile-preferences
- **Notifications**: https://pyri.app/settings-notification
- **AI Companion Settings**: https://pyri.app/settings-ai-companion

### Profile Setup Wizard
- **Personal Goal Setup**: https://pyri.app/personal-goal-setup
- **Cognitive Domain Preferences**: https://pyri.app/cognitive-domain-preferences
- **AI Companion Setup**: https://pyri.app/ai-companion-setup

### Admin Panel
- **User Management**: https://pyri.app/admin-user-management

### Error Pages
- **404 Page**: https://pyri.app/404
- **500 Page**: https://pyri.app/500
- **Maintenance Page**: https://pyri.app/maintenance

## Architecture

This is part of the Pyri 2026 monorepo with two main applications:
- **apps/web/** - PHP web application (this directory)
- **apps/ai/** - Python AI service (FastAPI + DSPy modules)

All AI functionality, LLM calls, and knowledge graph operations are handled by the AI service. The web application focuses on user interface and data persistence.