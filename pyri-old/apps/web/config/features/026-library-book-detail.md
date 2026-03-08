# Feature 026: Library Book Detail View

**Status**: Ready for Implementation  
**Priority**: High  
**Dependencies**: Feature 003 (Library), 017 (Reading Interface), Apple Rings component

---

## Overview

Create a comprehensive book detail page that users can access by clicking on book cards in the library. The page will display detailed book information, reading progress, user notes/highlights, and provide quick actions for reading and annotation management.

Use the exact same design as the static model in /s3/static-model/pyri-book-detail.html

## 1. Apple Rings Component Extraction

**File**: `/s3/assets/js/components/AppleRingsComponent.js`

Extract the existing apple rings progress indicator from `reading-interface.html:207-230` into a reusable component:

```javascript
class AppleRingsComponent {
  constructor(container, options = {}) {
    this.container = container;
    this.size = options.size || 32;
    this.showTooltips = options.showTooltips !== false;
    this.render();
  }

  render() {
    // Generate SVG with three rings (Reading, Comprehension, Engagement)
  }

  updateProgress(reading, comprehension, engagement) {
    // Update ring animations based on progress percentages
  }
}
```

## 2. Book Detail Page Creation

**File**: `/s3/pyri-book-detail.html`

Create responsive book detail page with sections:

### Page Structure:
- **Header Section**: Book cover, title, author, metadata
- **Progress Section**: Apple rings component, reading statistics
- **Content Overview**: Description, table of contents preview
- **User Activity**: Recent notes, highlights, bookmarks
- **Action Buttons**: Continue reading, start from beginning, export notes

### Key Information to Display:

**From `books` table:**
- `title`, `author`, `description`
- `cover_image`, `total_pages`, `format`
- `rating`, `genre_id`, `upload_date`
- `table_of_contents` (JSON)

**From `user_reading_progress` table:**
- `progress_percentage`, `current_page`
- `current_chapter_title`
- `comprehension_score`, `engagement_score`
- `reading_speed_wpm`, `total_reading_time_minutes`
- `notes_count`, `highlights_count`
- `last_read_at`

**From `user_notes` table:**
- Recent highlights and notes
- Note type distribution
- Most highlighted passages

## 3. API Endpoint Development

**File**: `/api/pyri-book-detail---.php`

Create API endpoint to serve comprehensive book data:

```php
// GET: Retrieve book details with user progress
// Parameters: book_id, user_id
// Returns: Combined data from books, user_reading_progress, user_notes tables
```

**File**: `/openapi/pyri-book-detail---.php`

Add OpenAPI annotations following path consistency rules (without `/api` prefix).

## 4. Frontend JavaScript Implementation

**File**: `/s3/assets/js/pyri-book-detail.js`

Implement page functionality:
- Load book data via API
- Initialize Apple Rings component
- Handle reading actions (continue, start fresh)
- Display notes/highlights with pagination
- Implement table of contents navigation

## 5. Responsive Design & Styling

**File**: `/s3/assets/css/pyri-book-detail.css`

Create styles for:
- Book cover display (responsive sizing)
- Progress visualization layout
- Notes/highlights cards
- Action button styling
- Mobile-optimized layout

## 6. Library Integration

**File**: `/s3/assets/js/library.js`

Update library page to:
- Add click handlers to book cards
- Generate proper URLs: `/pyri-book-detail?book_id={id}`
- Ensure cards show "detail view available" indicator for books with reading progress

## 7. URL Routing

**File**: `/.htaccess`

Ensure SEO-friendly URL routing:
```apache
RewriteRule ^pyri-book-detail$ /s3/pyri-book-detail.html [L]
```

## 8. Database Optimizations

Consider adding indexes for performance:
```sql
-- Add indexes for efficient book detail queries
CREATE INDEX idx_user_reading_progress_book_user ON user_reading_progress(book_id, user_id);
CREATE INDEX idx_user_notes_book_user_recent ON user_notes(book_id, user_id, created_at DESC);
```

## 9. Testing Requirements

**Frontend Testing** (Mandatory per CLAUDE.md):
- Use Puppeteer/Playwright MCP to test all JavaScript functionality
- Verify no console errors
- Test responsive design on different screen sizes
- Test Apple Rings component animation
- Verify proper book data loading and display

**Database Testing**:
- Test API with various book states (new, in-progress, completed)
- Verify proper handling of books without user progress
- Test with books that have many notes vs. few notes

## 10. Security Considerations

- Validate user access to requested book
- Ensure user can only see their own reading progress and notes
- Sanitize all user-generated content (notes, highlights)
- Implement proper error handling for non-existent books

## Implementation Order

1. Extract and test Apple Rings component
2. Create basic book detail HTML page structure
3. Develop API endpoint with OpenAPI annotations
4. Implement frontend JavaScript and API integration
5. Add CSS styling and responsive design
6. Update library page integration
7. Regenerate API client with `npm run build-client`
8. Test functionality with Puppeteer/Playwright

## Success Criteria

- ✅ Users can click any book card in library to view detailed information
- ✅ Book detail page displays comprehensive reading progress with Apple Rings
- ✅ Users can access their notes, highlights, and bookmarks for the book
- ✅ Page provides clear actions to continue reading or start fresh
- ✅ All JavaScript functionality works without console errors
- ✅ Page is fully responsive and follows Pyri design patterns
- ✅ API follows OpenAPI path consistency rules

## References

- Apple Rings component: `/s3/reading-interface.html:207-230`
- Database schema: `books`, `user_reading_progress`, `user_notes` tables
- Existing library page: `/s3/library.html`
- URL routing: `/.htaccess`
- OpenAPI path consistency: CLAUDE.md section on OpenAPI Documentation