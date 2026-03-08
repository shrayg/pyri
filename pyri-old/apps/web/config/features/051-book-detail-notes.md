# Feature 051: Book Detail - Permanent Notes Integration

## Overview
Fill the Permanent Notes section in [pyri-book-detail.html](../../s3/pyri-book-detail.html) with data from the Persona service GraphUIData API.

## Implementation

### Backend Changes
**File**: [api/pyri-book-detail---.php](../../api/pyri-book-detail---.php)

Updated to use **Persona GraphUIData API** with `book_id` filter:

```php
// Use GraphUIData API with book_id filter to retrieve insights
$personaResponse = $personaApi->getGraphUiDataApiV1UsersUserIdGraphUiDataGet(
    $user_id,
    (int)$book_id,  // Filter by book ID
    null,           // highlight_id
    null            // writing_id
);

// Parse insights from response
foreach ($personaData['insights'] as $index => $insight) {
    // Parse bloom_level string (e.g., "Remember", "Apply") to numeric value
    $bloomLevelStr = $insight['bloom_level'] ?? 'Understand';
    $bloomLevel = array_search($bloomLevelStr, $bloomLabels) ?: 2;

    $permanentNotes[] = [
        'id' => $insight['id'] ?? 'insight_' . $index,
        'title' => $insight['description'] ?? 'Untitled Insight',
        'confidence_percent' => round(($insight['confidence'] ?? 0.5) * 100),
        'bloom_level' => $bloomLevel,
        'bloom_label' => $bloomLabels[$bloomLevel],
        'icon' => $bloomIcons[$bloomLevel],
        'related_insights_count' => 1,
        'source' => $insight['source'] ?? 'Unknown'
    ];
}
```

**Key Changes**:
- Replaced `askInsightsApiV1UsersUserIdAskPost()` (Ask API) with `getGraphUiDataApiV1UsersUserIdGraphUiDataGet()`
- Added `book_id` parameter to filter insights for the specific book
- Uses GraphUIData insights (high-confidence nodes with confidence >= 0.7)

### Frontend Display
**File**: [s3/assets/js/pyri-book-detail.js](../../s3/assets/js/pyri-book-detail.js)

Permanent notes are displayed with:
- Title (entity description)
- Confidence percentage
- Bloom's taxonomy level (Remember, Understand, Apply, Analyze, Evaluate, Create)
- Bloom level icon
- Related insights count

**Pagination**:
- Shows 5 notes by default
- "View All" link to expand/collapse full list
- Handled on frontend

## Data Flow
```
Book Detail Page → pyri-book-detail--- API
  ↓
  Persona Client: getGraphUiDataApiV1UsersUserIdGraphUiDataGet(user_id, book_id, null, null)
  ↓
  Persona Service: Returns insights filtered by book_id
  ↓
  API transforms insights to permanent notes format
  ↓
  Frontend renders permanent notes with Bloom levels
```

## Status
✅ **COMPLETED** - Permanent Notes section now populated with book-specific insights from Persona GraphUIData API using book_id filter.