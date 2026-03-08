# Feature 072: Apple-Style Progress Rings Scoring

Apple-style progress rings in the reading interface showing real-time Reading, Comprehension, and Engagement scores.

## Scope
- Display three circular progress rings (Apple Watch activity rings style)
- Calculate and display real-time scores for:
  - **Reading Progress**: Percentage of book read (from local database)
  - **Comprehension**: Based on Bloom's Taxonomy cognitive levels (from Persona microservice)
  - **Engagement**: Composite score from highlights, notes, chat, reading time, sessions

## Components

### Backend
- `components/scoring/ComprehensionScoreCalculator.php` - Fetches CognitiveLevel nodes from Persona API and calculates weighted Bloom's Taxonomy score
- `components/scoring/EngagementScoreCalculator.php` - Calculates composite engagement from:
  - Highlights per 1k words (25%)
  - Notes per 1k words (25%)
  - Chat messages per chapter from pyri-chat microservice (20%)
  - Reading time ratio vs expected (15%)
  - Return reading sessions (15%)
- `api/reading-interface---.php` - `calculate_scores` action endpoint

### Frontend
- `s3/assets/js/ProgressTracker.js` - SVG ring rendering and score fetching
- Reading interface page integration

## Data Sources
- **Reading Progress**: `user_reading_progress` table (progress_percentage)
- **Comprehension**: Persona API `/api/v1/users/{user_id}/graph-ui-data` - counts CognitiveLevel nodes by Bloom level
- **Engagement**:
  - Local: `highlights`, `user_notes`, `user_reading_progress` tables
  - Remote: pyri-chat microservice `/chat/book/history` for chat message count

## Score Calculation

### Comprehension (Bloom's Taxonomy)
Weighted average based on cognitive level distribution:
- Remember (weight 1), Understand (2), Apply (3), Analyze (4), Evaluate (5), Create (6)
- Score = (weighted sum / max possible) * 100

### Engagement (Composite)
Each component normalized to 0-100%, then weighted:
- Highlights: 10 per 1k words = 100%
- Notes: 5 per 1k words = 100%
- Chat: 20 messages per chapter = 100%
- Time ratio: 2x expected reading time = 100%
- Sessions: 10 return visits = 100%
