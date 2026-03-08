# Readwise Notes Feature - Affected Files Inventory

## Database Schema Column Usage Audit
Files that reference columns moving from `user_notes` to `highlights` table:
- `selected_text`
- `highlight_color` 
- `character_start`
- `character_end`
- `before_text`
- `after_text`

---

## 1. API Endpoints

### Core Note/Highlight APIs
- `/api/reading-interface---.php`
  - Uses: All columns for save_note, get_notes, delete_note
  - Critical functions: Note CRUD operations, highlight management
  
- `/api/pyri-book-detail---.php`
  - Uses: All columns for note display and import
  - Critical functions: import_annotations, get_notes_for_book
  
- `/api/library---search.php`
  - Uses: selected_text, highlight_color for search
  - Critical functions: Full-text search in notes

### OpenAPI Documentation
- `/openapi/reading-interface---.php`
- `/openapi/pyri-book-detail---.php`

---

## 2. Console Scripts & Jobs

### Embedding Generation
- `/console/generate_note_embeddings.php`
  - Uses: selected_text, note_text combination for embeddings
  - Critical: Vector search functionality depends on this

---

## 3. Database Migrations

### Existing Vector Tables
- `/migrations/20250801122716_create_vector_database_tables.php`
  - Defines vector_user_notes table with selected_text, combined_text

---

## 4. Frontend JavaScript

### API Models (Auto-generated)
- `/s3/assets/js/open-api/generated/pyri.api/src/model/ApiReadingInterfacePostRequestOneOf.js`
  - Uses: All highlight columns in API requests
  
- `/s3/assets/js/open-api/generated/pyri.api/src/model/PyriBookDetailRecentNote.js`
  - Uses: All highlight columns for note display

### UI Components  
- `/s3/assets/js/reading-interface.js`
- `/s3/assets/js/reading-interface-modular.js`
- `/s3/assets/js/reading-interface-new.js`
  - All handle highlight creation, display, and interaction

---

## 5. Import/Export Functionality

### Annotation Import
- `/api/pyri-book-detail---.php`
  - Function: `importAnnotations()`
  - Processes Google Play Books exports
  - Creates notes with highlights from external sources

---

## 6. Search & Vector Components

### Vector Search
- `/console/generate_note_embeddings.php`
  - Generates embeddings combining selected_text + note_text
  
### Full-text Search
- `/api/library---search.php`
  - Searches within selected_text using MySQL FULLTEXT

---

## 7. Statistics & Analytics

### Reading Progress
- `/api/reading-interface---.php`
  - Tracks highlights_count in user_reading_progress table
  
### Book Statistics
- Various endpoints track note/highlight counts

---

## 8. AI & Vector Search Components (HIGH RISK)

### Vector Search Infrastructure
- `/components/ai/VectorSearchService.php`
  - Uses: selected_text, character_start for vector search results
  - Critical: JOIN queries with user_notes table
  
- `/components/ai/RAGFoundation.php`
  - Dependencies: Vector search functionality
  - May need updates for new schema

### Embedding Management
- `/components/NoteEmbeddingManager.php`
  - Manages note embedding generation and storage
  - Critical for vector search functionality

### Background Processing
- `/components/queue/BackgroundJobQueue.php`
  - Handles async job processing for embeddings
  - May process note/highlight data

### AI Integration
- `/api/shared/writing-workspace-ai.inc.php`
  - AI features for writing workspace
  - May reference note structures

---

## 9. Frontend Modular Components

### Reading Interface Modules
- `/s3/assets/js/reading-interface-modules/NotesManager.js`
  - Core note management functionality
  - Handles highlight creation and interaction
  
- `/s3/assets/js/reading-interface-modules/EventManager.js`
  - Event handling for note/highlight interactions
  - Critical for UI responsiveness

---

## Critical Dependencies Map

```
user_notes table
├── API Layer
│   ├── reading-interface---.php (CRUD operations)
│   ├── pyri-book-detail---.php (display & import)
│   └── library---search.php (search)
├── Background Processing
│   └── generate_note_embeddings.php (vector embeddings)
├── Frontend
│   ├── reading-interface*.js (UI interaction)
│   └── OpenAPI generated models
├── Import/Export
│   └── importAnnotations() function
└── Analytics
    └── user_reading_progress updates
```

---

## Migration Risk Assessment

### HIGH RISK Components
1. **Embedding Generation**: Must maintain vector search functionality
2. **Import Functionality**: External data format compatibility
3. **Reading Interface**: Complex UI interactions with highlights

### MEDIUM RISK Components
1. **Search Functions**: Both vector and full-text
2. **Statistics Tracking**: Accurate counts must be maintained
3. **API Client**: Auto-generated, needs regeneration

### LOW RISK Components  
1. **OpenAPI Documentation**: Can be updated incrementally
2. **Display-only views**: Can adapt to new schema easily

---

## Next Steps
1. Create database migration with proper data preservation
2. Update embedding generation to handle separated tables
3. Modify import functionality to create highlights + notes
4. Update all API endpoints with JOIN queries
5. Regenerate API client after OpenAPI updates
6. Test all functionality comprehensively