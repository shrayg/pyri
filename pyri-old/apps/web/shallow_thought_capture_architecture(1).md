# Minimal Architecture Document: Shallow Thought Capture
**Feature**: Highlights & Notes in Pyri eBook Reader  
**Last Updated**: October 2025  
**Status**: Current Implementation

---

## 1. Context (C4-1)

**Goal**: Pyri eBook reader with highlights/notes; AI layer adds detection & reflection on user annotations.

**System Overview**: Users can highlight text while reading books, add notes to highlights, and import existing highlights from Kindle/Google Play Books. The system captures these "shallow thoughts" and the AI layer (via Chat Microservice) can detect patterns, offer reflections, and connect related ideas across books.

**External Dependencies**:
- **AWS Cognito**: User authentication, JWT session management
- **AWS CloudFront + S3**: Static frontend hosting (production environment)
- **AWS API Gateway + EC2**: Backend API hosting (production: Apache, PHP, MySQL)
- **MySQL 8**: Primary data store for users, books, highlights, notes, reading progress
- **Chat Microservice (Node.js)**: Separate microservice repository
  - PostgreSQL with pgvector (embeddings) and Apache AGE (graph data)
  - OpenAI API integration for text embedding and LLM completions
  - Handles AI processing, vector similarity, knowledge graph
- **Analytics**: Not yet implemented
- **Push Notifications**: Not yet implemented

**Code Repositories**:
- **Main Pyri Repo**: `/var/www/html`
  - Frontend: `./s3/` folder
  - Backend API: `./api/` folder
  - Documentation: `./CLAUDE.MD`
- **Chat Microservice**: Separate Node.js repository (runs on `pyri-chat:3000` or `172.19.0.3:3000`)

---

## 2. Containers (C4-2)

### Web/App Client (Static HTML + JavaScript)
- **Tech Stack**: HTML5, vanilla JavaScript, CSS, Bootstrap, jQuery
- **Routing**: SEO-friendly URLs via `.htaccess` mod_rewrite
  - Example: `/reading-interface` → `./s3/reading-interface.html`
- **State Management**: localStorage and sessionStorage for auth tokens and user state
- **API Client**: OpenAPI Swagger-generated JavaScript client (`PyriAPIClient`)
  - Location: `./s3/assets/js/open-api/generated/pyri.api/`
  - Singleton pattern with JWT authentication
- **Key Pages**:
  - `/reading-interface?book_id={id}` - Book reader with highlights
  - `/library` - Book browsing and upload
  - `/writing-workspace` - Writing/note-taking interface

### Backend API (PHP 8.0.9)
- **Framework**: Custom PHP with Apache, no framework
- **Key Components**:
  - EPUB Parser: `./components/parsers/robust/RobustEpubParser.php`
  - Notes Importer: `./components/parsers/notes/KindleNotebookParser.php`
  - Highlight/Annotation CRUD: `./api/reading-interface---.php` (handles all reading operations)
  - Database Layer: `./api/shared/db.inc.php` (PDO-based)
  - Transaction Helpers: `./api/shared/transaction_helpers.php` (mandatory for multi-step operations)
- **Database**: MySQL 8 (local: port 3307, credentials in `./config/config.inc.php`)
- **Authentication**: AWS Cognito JWT validation
- **Logging**: Custom `flog()` function (levels: DEBUG, INFO, WARNING, ERROR, FATAL)
  - API access: `./log/api-access.log`
  - API errors: `./log/api-error.log`
  - SQL queries: `./log/sql.log`

### Chat Microservice (Node.js/TypeScript)
- **Host**: `pyri-chat:3000` (Docker network) or `172.19.0.3:3000`
- **Framework**: Express.js
- **Configuration**:
  - `CHAT_MICROSERVICE_HOST`: Service hostname (default: pyri-chat)
  - `CHAT_MICROSERVICE_PORT`: Service port (default: 3000)
  - `CHAT_MICROSERVICE_BASE_URL`: Full base URL (http://pyri-chat:3000)
- **Key Services**:
  - Books Service: Vector embedding generation for book content
  - Chat Service: Conversation management with LangGraph
  - Personal Knowledge Graph (PKG): Connects highlights/notes across books for pattern detection
- **Database**: PostgreSQL with pgvector + Apache AGE extensions
- **Queue**: PG Boss (PostgreSQL-based job queue)
- **Integration**: PHP backend calls microservice via OpenAPI client (`./components/chat/lib/Api/BooksApi.php`)

### Data Stores

**MySQL 8 (Primary)**:
- **Highlights Table**: `highlights` (stores selected text, color, position data)
  - Migration: `./migrations/20250826062826_separate_highlights_from_notes.php`
- **Notes Table**: `user_notes` (stores note text, linked to highlights via `highlight_id`)
- **Import Tables**: `annotation_import_status`, `annotation_import_files`
  - Migrations: `./migrations/20250902204424_create_annotation_import_status_table.php`
- Common tables: `users`, `books`, `user_book_progress`, `user_reading_progress`, etc.
- Migration system: Phinx (`vendor/bin/phinx`)

**PostgreSQL (Chat Microservice)**:
- `books`, `bookContent`, `bookChunks`
- Vector embeddings for semantic search
- Graph data for knowledge connections

### Event/Analytics Pipeline
- **Status**: Not yet implemented

---

## 3. Components (C4-3)

### Reader UI Component
- **Location**: `./s3/reading-interface.html`
- **JavaScript**: Modular architecture
  - Main: `./s3/assets/js/reading-interface-modular.js`
  - Modules: `./s3/assets/js/reading-interface-modules/`
    - `NotesManager.js` - Handles highlights, notes, and annotations
    - `ChapterManager.js` - Chapter navigation
    - `UIManager.js` - UI state and theme management
    - `TOCManager.js` - Table of contents
    - `ProgressTracker.js` - Reading progress tracking
    - `EventManager.js` - Event handling
    - `SearchManager.js` - Content search
- **Capabilities**:
  - Text selection handling (vanilla JavaScript with Range API)
  - Highlight creation overlay/modal (#noteModal)
  - Note attachment to highlights
  - Display of existing highlights on page load
- **Highlight Display**: CSS classes in `./s3/assets/css/reading-interface.css`
  - `.highlight-yellow`, `.highlight-green`, `.highlight-blue`, `.highlight-purple`
  - `.pulse-highlight` for animation effects
  - Theme-aware (`.theme-dark` variants)
- **Selection Library**: Browser native Range/Selection API (no third-party libraries)

### Annotation API (Backend PHP)
- **Controller File**: `./api/reading-interface---.php`
- **OpenAPI Spec**: `./openapi/reading-interface---.php`
- **URL Pattern**: `/api/reading-interface---` (no `/v1/` prefix based on URL routing rules)
- **Operations**:
  - `get_notes` - Retrieve all highlights and notes for a book
  - `save_note` - Create new highlight and/or note
  - `update_note` - Update existing note text
  - `delete_highlight` - Remove highlight and associated note
- **Key Functions**:
  - `getBookNotes($userId, $bookId)` - Lines 676-718
  - `saveNote($userId, $bookId, $noteData)` - Lines 720-775 (with transaction safety)
  - `deleteHighlight($userId, $bookId, $requestData)` - Line 1328+
- **Transaction Safety**: Uses `mysqli_begin_transaction()` for multi-step operations
- **OpenAPI Annotations**: Located in `./openapi/reading-interface---.php` (separated from implementation)

### Note Storage Schema
- **Primary Tables** (Separated Architecture - Readwise-like):

  **highlights table** (stores selected text and position):
  ```sql
  CREATE TABLE highlights (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    selected_text TEXT NOT NULL,
    highlight_color VARCHAR(20) DEFAULT 'yellow',
    chapter_number INT NOT NULL,
    page_number INT NULL,
    character_start INT NULL,
    character_end INT NULL,
    before_text TEXT NULL,
    after_text TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    INDEX idx_user_book (user_id, book_id),
    INDEX idx_chapter (book_id, chapter_number)
  )
  ```

  **user_notes table** (stores note text, linked to highlights):
  ```sql
  CREATE TABLE user_notes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    highlight_id INT NULL,  -- References highlights.id
    note_type VARCHAR(50),
    note_text TEXT,
    chapter_number INT,
    page_number INT,
    is_private BOOLEAN DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (highlight_id) REFERENCES highlights(id) ON DELETE CASCADE
  )
  ```

- **Migration**: `./migrations/20250826062826_separate_highlights_from_notes.php`
- **Data Access**: Direct SQL queries in `./api/reading-interface---.php` (no separate model layer)

### Import/Sync Components
- **Kindle Importer**: `./components/parsers/notes/KindleNotebookParser.php`
  - Parses Kindle "My Clippings.txt" format
  - Extracts highlights, notes, bookmarks
- **Import Status Tracking**:
  - Tables: `annotation_import_status`, `annotation_import_files`
  - Tracks import progress, matched/unmatched annotations, duplicates
- **Background Queue**: Chat Microservice background jobs table for async processing
  - Migration: `./migrations/20250920184228_create_chat_microservice_jobs_table.php`
- **Offline Support**: Not yet implemented (highlights are saved immediately via API)

### Telemetry/Analytics
- **Status**: Not yet implemented
- **Future Plans**: [SPECIFY: If there are plans for event tracking]

---

## 4. Contracts & Schemas (Copy-Pasteable)

### REST API Endpoints

**Important**: All endpoints use base path `/api/` (defined in `.htaccess` rewrite rules). OpenAPI annotations do NOT include `/api/` prefix.

#### Actual Endpoints (from implementation)

**Base Controller**: `/api/reading-interface---`

```
GET  /api/reading-interface---?action=get_notes&book_id={bookId}
POST /api/reading-interface---?action=save_note
POST /api/reading-interface---?action=update_note
POST /api/reading-interface---?action=delete_highlight
```

#### Example Request/Response Format (actual implementation)

**Create Highlight & Note**:
```http
POST /api/reading-interface---?action=save_note
Authorization: Bearer {cognito_jwt_token}
Content-Type: application/json

{
  "book_id": 123,
  "selected_text": "Selected text from book",
  "content": "My thoughts on this passage",
  "highlight_color": "yellow",
  "chapter_number": 3,
  "page_number": 45,
  "character_start": 1234,
  "character_end": 1450,
  "before_text": "...context before...",
  "after_text": "...context after..."
}

Response (200 OK):
{
  "success": true,
  "data": {
    "note_id": 789,
    "highlight_id": 456,
    "message": "Note saved successfully"
  }
}
```

**Get All Highlights & Notes for Book**:
```http
GET /api/reading-interface---?action=get_notes&book_id=123
Authorization: Bearer {cognito_jwt_token}

Response (200 OK):
{
  "success": true,
  "data": {
    "notes": [
      {
        "highlight_id": 456,
        "id": 789,
        "user_id": 1,
        "book_id": 123,
        "selected_text": "Selected text from book",
        "note_text": "My thoughts on this passage",
        "highlight_color": "yellow",
        "chapter_number": 3,
        "character_start": 1234,
        "character_end": 1450,
        "before_text": "...context before...",
        "after_text": "...context after...",
        "chapter_title": "Chapter Title",
        "created_at": "2025-10-09T12:34:56",
        "updated_at": "2025-10-09T12:34:56",
        "note_type": "highlight"
      }
    ]
  }
}
```

**Update Note Text**:
```http
POST /api/reading-interface---?action=update_note
Authorization: Bearer {cognito_jwt_token}
Content-Type: application/json

{
  "book_id": 123,
  "note_id": 789,
  "content": "Updated note text"
}
```

**Delete Highlight (and associated note)**:
```http
POST /api/reading-interface---?action=delete_highlight
Authorization: Bearer {cognito_jwt_token}
Content-Type: application/json

{
  "book_id": 123,
  "highlight_id": 456
}
```

### Database Schema

#### Actual MySQL Schema (from migrations)

**highlights table** - Stores selected text and position data:
```sql
CREATE TABLE IF NOT EXISTS highlights (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  book_id INT NOT NULL,
  selected_text TEXT NOT NULL,
  highlight_color VARCHAR(20) DEFAULT 'yellow',
  chapter_number INT NOT NULL,
  page_number INT NULL,
  character_start INT NULL,
  character_end INT NULL,
  before_text TEXT NULL,
  after_text TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  INDEX idx_user_book (user_id, book_id),
  INDEX idx_chapter (book_id, chapter_number),
  INDEX idx_character_position (book_id, chapter_number, character_start, character_end),
  FULLTEXT INDEX idx_selected_text (selected_text)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**user_notes table** - Stores note text linked to highlights:
```sql
CREATE TABLE user_notes (
  id INT PRIMARY KEY AUTO_INCREMENT,
  user_id INT NOT NULL,
  book_id INT NOT NULL,
  highlight_id INT NULL,
  note_type VARCHAR(50),
  note_text TEXT,
  chapter_number INT,
  page_number INT,
  section_number INT,
  is_private BOOLEAN DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  FOREIGN KEY (highlight_id) REFERENCES highlights(id) ON DELETE CASCADE
);
```

**Migration**: `./migrations/20250826062826_separate_highlights_from_notes.php`
**Fulltext Index**: `./migrations/20250916123501_add_fulltext_index_to_highlights.php`

### Analytics Event Schema

**Status**: Not yet implemented

**Future Event Design** (for when analytics is implemented):

```javascript
// Event: highlight_created (proposed)
{
  "event": "highlight_created",
  "user_id": 1,
  "book_id": 123,
  "highlight_id": 789,
  "highlight_length": 216,
  "has_note": true,
  "color": "yellow",
  "timestamp": "2025-10-09T12:34:56Z"
}

// Event: highlight_updated (proposed)
{
  "event": "highlight_updated",
  "user_id": 1,
  "highlight_id": 789,
  "update_type": "note_added",
  "timestamp": "2025-10-09T12:35:10Z"
}

// Event: highlight_deleted (proposed)
{
  "event": "highlight_deleted",
  "user_id": 1,
  "highlight_id": 789,
  "timestamp": "2025-10-09T12:36:00Z"
}
```

---

## 5. Extension Points (AI Hooks)

### Client-Side Events Available for AI Integration

**Current Implementation**: Events are managed through `EventManager.js` module

**Available Module Methods** (potential AI integration points):
- `NotesManager.saveNoteToAPI()` - Called when highlight/note is created
- `NotesManager.updateNote()` - Called when note is updated
- `NotesManager.deleteNote()` - Called when highlight/note is deleted
- `ChapterManager.loadChapter()` - Called on chapter navigation
- `ProgressTracker.updateProgress()` - Called on reading progress changes

**AI Integration Pattern** (proposed):
```javascript
// In NotesManager.js - after successful save
await this.readingApi.saveNote(noteData);
// Hook for AI analysis
if (window.PyriAI && window.PyriAI.onHighlightCreated) {
  await window.PyriAI.onHighlightCreated(noteData);
}
```

**Custom Events** (to be implemented for AI integration):
- `pyri:highlightCreated` - Fired when user creates highlight
- `pyri:highlightUpdated` - Fired when note/color modified
- `pyri:highlightDeleted` - Fired when highlight removed
- `pyri:chapterChanged` - Fired when entering new chapter
- `pyri:readingSessionStart` - Fired when book opened
- `pyri:readingSessionEnd` - Fired when book closed

### UI Slots for AI Features

**Existing UI Components** (available for AI integration):

- **Right Sidebar Panel** (`#right-pane`):
  - Currently contains: Notes list, filters, search
  - CSS Selector: `#right-pane .notes-panel`
  - Available Space: Below notes list or as new tab
  - **Proposed AI Slot**: `#ai-insights-panel` - Show related highlights, patterns, themes

- **Note Modal** (`#noteModal`):
  - Location: Bootstrap modal for creating/editing notes
  - CSS Selector: `#noteModal .modal-body`
  - **Proposed AI Slot**: `#ai-suggestions` - AI-generated note suggestions during creation

- **Highlight Context Menu**:
  - Location: Appears on highlight hover/click
  - CSS Class: `.highlight-context-menu-item`
  - **Proposed AI Slot**: Add menu item "AI Insights" to show analysis

- **Book Content Area** (`#book-content`):
  - Highlights rendered with: `.highlight-yellow`, `.highlight-green`, `.highlight-blue`, `.highlight-purple`
  - **Proposed AI Badge**: Add `.ai-insight-badge` adjacent to highlights with detected patterns

**CSS Classes for AI Features** (to be implemented):
- `.ai-insight-badge` - Small badge icon next to highlights
- `.ai-panel` - Container for AI insights
- `.ai-suggestion` - Individual AI suggestion item
- `.ai-connection` - Visual connector between related highlights

### Chat Microservice AI Hooks

**Microservice Capabilities**:
- **Vector Embeddings**: Generate embeddings for book content via BooksApi
- **Personal Knowledge Graph (PKG)**:
  - Connects highlights/notes across books
  - Detects patterns and relationships
  - Tables: `pkg_knowledge_nodes`, `pkg_evidence`, `pkg_relationships`
  - Migrations: `./migrations/20250813124115_create_p_k_g_tables.php`
- **LangGraph Workflows**: AI reasoning and conversation management
- **Specialized Agents**: Intent classification, triage, contextual query handling

**Integration Pattern**:
```php
// From PHP backend - send book content to microservice
require_once __DIR__ . '/components/chat/lib/Api/BooksApi.php';

$config = \Chat\Client\Configuration::getDefaultConfiguration();
$config->setHost(CHAT_MICROSERVICE_BASE_URL);

$booksApi = new \Chat\Client\Api\BooksApi(
    new \GuzzleHttp\Client(),
    $config
);

// Upload book for embedding generation
$bookUpload = new \Chat\Client\Model\BookUpload([
    'book_id' => $bookId,
    'title' => $bookTitle,
    'author' => $bookAuthor,
    'chapters' => $chaptersArray
]);

$response = $booksApi->booksUploadPost($bookUpload);
```

**Future Highlight Analysis Endpoint** (proposed):
```php
// Analyze highlight for patterns and connections
POST http://pyri-chat:3000/highlights/analyze
{
  "highlight_id": 456,
  "selected_text": "...",
  "book_context": {...}
}
```

### Feature Flags & Configuration

**Config Locations**:
- `./config/config.inc.php` - Main application config
- `./config/environment-constants.php` - Environment-specific constants

**Existing Chat Microservice Config** (from environment-constants.php):
```php
// Chat Microservice Configuration
define('CHAT_MICROSERVICE_HOST', Environment::get('CHAT_MICROSERVICE_HOST', 'pyri-chat'));
define('CHAT_MICROSERVICE_PORT', Environment::get('CHAT_MICROSERVICE_PORT', '3000'));
define('CHAT_MICROSERVICE_BASE_URL', Environment::get(
    'CHAT_MICROSERVICE_BASE_URL',
    'http://' . CHAT_MICROSERVICE_HOST . ':' . CHAT_MICROSERVICE_PORT
));
```

**Proposed AI Feature Flags** (to be added):
```php
// AI Insights Configuration
define('AI_INSIGHTS_ENABLED', Environment::get('AI_INSIGHTS_ENABLED', false));
define('AUTO_HIGHLIGHT_ANALYSIS', Environment::get('AUTO_HIGHLIGHT_ANALYSIS', false));
define('PKG_SIMILARITY_THRESHOLD', Environment::get('PKG_SIMILARITY_THRESHOLD', 0.75));
define('AI_SUGGESTION_MIN_HIGHLIGHTS', Environment::get('AI_SUGGESTION_MIN_HIGHLIGHTS', 3));
```

---

## 6. Non-Functional Requirements

### Performance Budgets
- **Highlight Create (p95)**: [FIND IN CODE: Any performance requirements documented?]
- **Highlight Load for Book (p95)**: Target < 500ms for 100 highlights
- **Page Render with Highlights**: Target < 1s initial render
- **AI Insight Generation**: Target < 3s (async in Chat Microservice)

### Transaction Safety (MANDATORY)
- **Requirement**: All multi-step database operations MUST use `executeInTransaction()`
- **Code**: `./api/shared/transaction_helpers.php`
- **Pattern**:
```php
require_once __DIR__ . '/../../api/shared/transaction_helpers.php';

$result = executeInTransaction($pdo, function($pdo) use ($data) {
    // Step 1: Insert highlight
    $stmt = $pdo->prepare("INSERT INTO highlights ...");
    // Step 2: Update book statistics
    $stmt = $pdo->prepare("UPDATE books ...");
    return $highlightId;
});
```

### Testing Requirements

**Frontend Testing (MANDATORY)**:
- Use Puppeteer MCP before marking feature complete
- Test all JavaScript methods/functions on page
- Monitor browser console for errors
- Test authentication flow:
```javascript
// Puppeteer pattern
await mcp_puppeteer_navigate('http://localhost');
await mcp_puppeteer_evaluate(`
  localStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
  sessionStorage.setItem('auth_token', 'test-jwt-token-for-puppeteer');
`);
await mcp_puppeteer_navigate('http://localhost/reading-interface?book_id=15');
```

**Backend Testing**:
- Use test authentication: `Authorization: Bearer test-jwt-token-for-puppeteer`
- Test user ID: 1 (puppeteer@test.local)

### Accessibility
- **WCAG Level**: [FIND IN CODE: Any accessibility requirements?]
- **Keyboard Navigation**: Highlight creation should work with keyboard
- **Screen Readers**: ARIA labels for highlight actions
- **Color Contrast**: Highlight colors must meet WCAG AA standards

### Logging & Debugging
- **Function**: Use `flog($level, $message, $type)` for all logging
- **Levels**: LEVEL_DEBUG, LEVEL_INFO, LEVEL_WARNING, LEVEL_ERROR, LEVEL_FATAL
- **Types**: 'general', 'api', 'sql', 'auth', 'security'
- **Example**: `flog(LEVEL_INFO, 'Highlight created', 'api');`

### Security
- **Authentication**: AWS Cognito JWT tokens (stored in localStorage/sessionStorage)
- **API Protection**: All endpoints validate JWT in `Authorization` header
- **File Access**: Highlights only accessible by owning user
- **SQL Injection**: Use PDO prepared statements (enforced by db.inc.php)

### Database Migrations
- **System**: Phinx migrations in `./migrations/`
- **Commands**:
  - Create: `vendor/bin/phinx create MigrationName`
  - Apply: `vendor/bin/phinx migrate`
  - Rollback: `vendor/bin/phinx rollback`
- **Testing**: MUST test migrations on fresh database before committing

---
---

**Development Server**: `http://localhost/` (configured in `./config/config.inc.php` as WEB_SERVER constant)  
**OpenAPI Docs**: `http://localhost/s3/assets/openAPI/`  
**Test User**: puppeteer@test.local (ID: 1, Token: test-jwt-token-for-puppeteer)  
**Last Updated**: October 2025
