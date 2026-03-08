# Feature 050: Personal Knowledge Graph (PKG) UI

## Overview
Graphic interface that fetches and visualizes the current user's Personal Knowledge Graph from the persona service (components/persona).

## Implementation

### Files Created
- **Frontend**: [s3/knowledge-graph.html](s3/knowledge-graph.html) - Main PKG UI page
- **JavaScript**: [s3/assets/js/knowledge-graph.js](s3/assets/js/knowledge-graph.js) - Graph visualization and interaction logic
- **CSS**: [s3/assets/css/knowledge-graph.css](s3/assets/css/knowledge-graph.css) - PKG-specific styles
- **Backend API**: [api/knowledge-graph---query.php](api/knowledge-graph---query.php) - API endpoint for graph data

### Architecture

#### 1. Data Flow
```
User → Frontend (knowledge-graph.html)
  ↓
  API Call: GET /api/knowledge-graph---query?action=get_user_graph
  ↓
  Backend (knowledge-graph---query.php)
  ↓
  Persona Service API (using Persona\Client OpenAPI client)
  ↓
  Returns: nodes, relationships, topics, insights
  ↓
  Frontend processes book_id from nodes
  ↓
  Frontend calls: GET /api/_book-info?action=get&id={book_id}
  ↓
  Renders: Graph visualization + Sources tab
```

#### 2. Persona Service Integration
The backend uses the **Persona OpenAPI Client** (`Persona\Client` namespace) to query the persona service:

```php
// API: api/knowledge-graph---query.php
$personaApi = new \Persona\Client\Api\DefaultApi(...);
$personaResponse = $personaApi->getGraphUiDataApiV1UsersUserIdGraphUiDataGet(
    $userId,
    $bookId,      // Filter by book ID
    $highlightId, // Filter by highlight ID
    $writingId    // Filter by writing ID
);
```

**Filter Parameters** (NEW):
- `book_id` - Filter nodes by book ID
- `highlight_id` - Filter nodes by highlight ID
- `writing_id` - Filter nodes by writing ID

#### 3. Sources Tab Implementation

**Data Flow**:
1. Persona service returns nodes with `book_id` property (array or single value)
2. Frontend extracts unique `book_id` values from nodes
3. Frontend calls `_book-info` API for each book to get metadata
4. Sources tab displays book cards with:
   - Book title
   - Author
   - Last read date
   - Connection count (number of nodes from this book)

**Key Features**:
- Sources list **always shows all books** from initial unfiltered load
- Users can switch between book filters without deselecting first
- Connection counts are preserved from initial load (never change with filters)
- Clicking a source card filters the graph by `book_id` parameter

**Implementation Code**:
```javascript
// Extract book_ids from nodes
const bookIds = new Set();
graphData.nodes.forEach(node => {
    if (node.book_id) {
        const nodeBookIds = Array.isArray(node.book_id) ? node.book_id : [node.book_id];
        nodeBookIds.forEach(bookId => bookIds.add(bookId));
    }
});

// Fetch book info for each book_id
for (const bookId of bookIds) {
    const response = await fetch(`/api/_book-info?action=get&id=${bookId}`);
    // Store book metadata...
}

// On source click - filter by book_id
await loadGraphData({ book_id: bookId });
```

#### 4. UI Components

**Left Sidebar Tabs**:
- **Topics** - Grouped by discipline with entity counts
- **Insights** - High-confidence nodes (confidence >= 0.7)
- **Sources** - Books with connection counts (always shows all sources)
- **Options** - Graph display settings

**Main Canvas**:
- D3.js force-directed graph visualization
- Color-coded nodes by discipline
- Interactive zoom, pan, and drag
- Node click to view details

**Filtering**:
- Click topic → filters graph by discipline
- Click source → filters graph by `book_id` (backend API filter)
- Sources list remains visible for easy switching
- Click selected filter again → deselects and shows all nodes

## Technical Notes

### Authentication
Uses standard Pyri JWT authentication (same as other pages):
```javascript
const authToken = localStorage.getItem('auth_token');
fetch('/api/knowledge-graph---query', {
    headers: { 'Authorization': `Bearer ${authToken}` }
});
```

### Node Properties from Persona Service
Each node includes:
- `id` - Neo4j node ID
- `name` - Entity name
- `type` - Entity type (Concept, Character, Event, etc.)
- `discipline` - Academic discipline
- `bloom_level` - Bloom's taxonomy level
- `confidence` - Confidence score (0-1)
- `book_id` - Array of book IDs this node belongs to (NEW)
- `highlight_id` - Array of highlight IDs (NEW)
- `writing_id` - Array of writing IDs (NEW)

### State Management
- `originalSources` - Cached book list from initial load (never changes)
- `sourceConnectionCounts` - Node counts per book (never changes)
- `activeFilters` - Current selected filters (topic, source, insight)
- Graph data reloaded from API when filters change

## Filtering Behavior

### Topic Filtering
- **Opacity-based filtering** - no repositioning, redrawing, or reloading
- Clicking a topic highlights nodes where discipline matches the topic label
- Matched nodes show full opacity (1.0), non-matched nodes are dimmed (0.1 opacity)
- All nodes remain visible - only opacity changes
- Node counter updates to show highlighted count (e.g., "44 / 121 nodes")
- Topic counts calculated on frontend by counting actual nodes with matching discipline
- No camera movement or graph repositioning

### Insight Filtering
- **Highlight-based with zoom** - centers on matching node with connections visible
- Clicking an insight finds the matching node by name (with type preference)
- Highlights the node and its direct connections using the same logic as node click
- Centers camera on the node with `centerAt()` and zooms to level 0.5 (shows context)
- All other nodes remain visible but dimmed
- Shows node detail card in top-right corner
- Node counter shows highlighted nodes (e.g., "13 / 121 nodes")

### Source Filtering
- Filters graph by `book_id` parameter via backend API call
- Sources list always shows all books from initial unfiltered load
- Users can switch between source filters without deselecting first
- Connection counts preserved from initial load

### Key Filtering Principles
1. **No invisible nodes** - all nodes stay visible with different opacity levels
2. **Topic filters** = opacity-only changes, no repositioning
3. **Insight filters** = highlight + zoom + center on matching node
4. **Source filters** = backend filtering by book_id
5. **Single event handler** - `updateVisibleNodeCount()` recalculates on any filter change

## Dependencies
- **D3.js v7** - Graph visualization
- **Force-graph library** - Canvas-based 3D force-directed graph
- **Persona OpenAPI Client** - `Persona\Client` namespace (PHP)
- **Book Info API** - `/api/_book-info` for book metadata
- **Bootstrap 5** - UI components and styling