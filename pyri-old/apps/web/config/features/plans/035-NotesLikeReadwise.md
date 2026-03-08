# Implementation Plan: Readwise-Like Notes Feature (Feature 035)

## Overview
Transform the current highlight and notes system to replicate Readwise Reader functionality, separating highlights from notes while preserving ALL existing functionality including note imports, embeddings, vector search, console scripts, jobs, and book detail views.

## Current State Analysis
- Current system: Combined highlights and notes in single `user_notes` table
- **Critical Dependencies**: 
  - Note importing, embedding generation, vector search, reading interface loading
  - Console scripts for note processing
  - Background jobs handling notes
  - Book detail views displaying note statistics
  - Any cron jobs or batch processing scripts
- Highlights are created with selected text, notes can be added to highlights
- Context menu has delete functionality for highlights/notes
- Floating notes section exists with basic functionality

## Target State (Readwise-Like Behavior)
- **Highlights**: Separate table for text selection data (position, color, selected text)
- **Notes**: Contain only note content, reference highlights via `highlight_id`
- **Preserved Logic**: All existing import, embedding, search, loading, console scripts, jobs, and view functionality
- **Interaction**: Improved UX with proper save/cancel flows

---

## Phase 1: Comprehensive Code Audit

### 1.1 **CRITICAL**: Complete System Audit
- **Database Schema Usage Audit**:
  - Find ALL references to `user_notes` table columns that will be moved
  - Search for: `selected_text`, `highlight_color`, `character_start`, `character_end`, `before_text`, `after_text`
  - Search patterns: SQL queries, PHP array keys, JavaScript property access

- **File Categories to Audit**:
  1. **API Endpoints**: `/api/*.php`
  2. **Console Scripts**: `/console/*.php`, `/scripts/*.php` 
  3. **Background Jobs**: Search for job classes, queue workers
  4. **Book Detail Views**: Components showing note statistics/summaries
  5. **Import/Export Scripts**: Any data import/export functionality
  6. **Embedding Scripts**: Vector embedding generation
  7. **Search Components**: Vector search, full-text search
  8. **Cron Jobs**: `/cron/*.php`, `/cron/*.sh`
  9. **Migration Scripts**: Existing database migration files
  10. **Test Files**: Unit tests, integration tests

### 1.2 Specific Areas to Investigate
- **Console Scripts Search**:
  ```bash
  find /var/www/html -name "*.php" -path "*/console/*" -exec grep -l "user_notes\|selected_text\|highlight" {} \;
  find /var/www/html -name "*.php" -path "*/scripts/*" -exec grep -l "user_notes\|selected_text\|highlight" {} \;
  ```

- **Job Processing Search**:
  ```bash
  grep -r "user_notes\|selected_text\|highlight" /var/www/html --include="*.php" | grep -i "job\|queue\|worker\|process"
  ```

- **Book Detail Views Search**:
  ```bash
  grep -r "book.*detail\|detail.*book" /var/www/html --include="*.php" | grep -i "note\|highlight"
  ```

---

## Phase 2: Database Schema Changes & Logic Migration

### 2.1 Database Migration Design
- **File**: Create new Phinx migration `SeparateHighlightsFromNotes`
- **New `highlights` table**:
  ```sql
  CREATE TABLE highlights (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    book_id INT NOT NULL,
    selected_text TEXT NOT NULL,
    highlight_color VARCHAR(20) DEFAULT 'yellow',
    chapter_number INT NOT NULL,
    page_number INT NULL,
    character_start INT NOT NULL,
    character_end INT NOT NULL,
    before_text TEXT NULL,
    after_text TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
    INDEX idx_user_book (user_id, book_id),
    INDEX idx_chapter (book_id, chapter_number),
    INDEX idx_character_position (book_id, chapter_number, character_start, character_end)
  )
  ```

- **Modified `user_notes` table**:
  ```sql
  ALTER TABLE user_notes 
  ADD COLUMN highlight_id INT NULL AFTER book_id,
  ADD FOREIGN KEY (highlight_id) REFERENCES highlights(id) ON DELETE CASCADE;
  
  -- Remove columns that move to highlights table:
  ALTER TABLE user_notes 
  DROP COLUMN selected_text,
  DROP COLUMN highlight_color, 
  DROP COLUMN character_start,
  DROP COLUMN character_end,
  DROP COLUMN before_text,
  DROP COLUMN after_text;
  ```

### 2.2 Data Migration Strategy
- **Migration Script Process**:
  1. **Extract Highlight Data**: Create highlights from existing notes with selected_text
  2. **Update Notes References**: Link notes to their new highlights
  3. **Handle Standalone Notes**: Notes without highlights remain unchanged
  4. **Update Statistics**: Recalculate highlight counts in user/book statistics
  5. **Verify Integrity**: Ensure all relationships are preserved

---

## Phase 3: System Component Updates

### 3.1 Console Scripts Migration
- **Audit and Update**:
  - Note processing scripts
  - Embedding generation scripts
  - Data cleanup/maintenance scripts
  - User statistics calculation scripts
  - Book statistics calculation scripts
  - Any bulk note operations

- **Common Console Script Updates**:
  ```php
  // OLD: Direct user_notes query
  $notes = sqlQuery("SELECT * FROM user_notes WHERE selected_text != ''");
  
  // NEW: Join highlights and notes
  $notes = sqlQuery("
    SELECT n.*, h.selected_text, h.highlight_color, h.character_start, h.character_end 
    FROM user_notes n 
    LEFT JOIN highlights h ON n.highlight_id = h.id
  ");
  ```

### 3.2 Background Jobs Migration
- **Job Types to Update**:
  - Note embedding generation jobs
  - User statistics calculation jobs
  - Book processing jobs that count highlights/notes
  - Cleanup/archival jobs
  - Import processing jobs

- **Queue System Updates**:
  - Update job payloads to handle new schema
  - Modify job processors to query both tables
  - Ensure job retry logic handles schema changes

### 3.3 Book Detail Views Migration
- **Components to Update**:
  - Book statistics showing note/highlight counts
  - User progress tracking
  - Reading analytics
  - Export functionality
  - Note summaries and displays

- **Statistics Calculation Updates**:
  ```php
  // OLD: Count from user_notes
  SELECT 
    COUNT(*) as total_notes,
    COUNT(CASE WHEN selected_text != '' THEN 1 END) as highlights_count
  FROM user_notes 
  WHERE user_id = ? AND book_id = ?
  
  // NEW: Join both tables
  SELECT 
    COUNT(DISTINCT n.id) as total_notes,
    COUNT(DISTINCT h.id) as highlights_count
  FROM user_notes n
  LEFT JOIN highlights h ON n.highlight_id = h.id
  WHERE n.user_id = ? AND n.book_id = ?
  ```

### 3.4 Import/Export System Updates
- **Note Import Scripts**:
  - Update to create highlights AND notes
  - Handle both highlight+note and standalone note imports
  - Preserve import format compatibility
  - Update import validation logic

- **Export Scripts**:
  - Modify exports to include highlight data
  - Ensure export format compatibility
  - Update export queries to join both tables

### 3.5 Embedding and Search System Updates
- **Embedding Generation**:
  - Update embedding scripts to handle new schema
  - Generate embeddings for note content
  - Handle highlight context in embeddings
  - Update vector database storage

- **Search Functionality**:
  - Update vector search to query both tables
  - Modify full-text search logic
  - Preserve search result relevance
  - Update search result display formatting

---

## Phase 4: API and Frontend Updates

### 4.1 API Endpoint Modifications
- **File**: `/api/reading-interface---.php`
- **New Actions**:
  - `create_highlight`: Create highlight without note
  - `delete_highlight`: Delete highlight and associated notes
  - `get_highlights`: Get highlights for a book/chapter
- **Modified Actions**:
  - `save_note`: Handle highlight creation + note OR note-only
  - `delete_note`: Delete note but preserve highlight (new behavior)
  - `get_notes`: Return notes WITH highlight data via JOIN

### 4.2 Frontend Updates
- **Preserve Existing Functionality**: All current note display and interaction
- **Add New Readwise Behavior**: 
  - Text selection creates highlights immediately
  - Notes associate with highlights
  - Return saves notes, Shift+Enter for new lines
  - Empty text deletes note but preserves highlight
  - Save/Cancel buttons positioned in bottom right corner of floating note
  - Use button designs from design-template for consistent styling

---

## Phase 5: Comprehensive Testing Strategy

### 5.1 **MANDATORY**: System Integration Testing
- **Console Scripts Testing**:
  - Run all console scripts with test data
  - Verify outputs match expected results
  - Test error handling with new schema

- **Background Jobs Testing**:
  - Queue and process test jobs
  - Verify job payloads work with new schema
  - Test job retry and error scenarios

- **Book Detail Views Testing**:
  - Test all statistics calculations
  - Verify note/highlight counts are accurate
  - Test export/import roundtrip functionality

### 5.2 Data Migration Testing
- **Migration Integrity**:
  - Test with various data scenarios
  - Verify complex note/highlight combinations
  - Test rollback functionality
  - Performance testing with large datasets

### 5.3 Frontend and API Testing
- **Puppeteer MCP Testing**: No console errors, all functionality working
- **API Endpoint Testing**: All existing and new endpoints function correctly
- **Cross-browser Testing**: Text selection and highlighting work everywhere

---

## Implementation Priority Order

### **Phase 1 (CRITICAL)**: Complete System Audit
1. **Find ALL Code**: Comprehensive search for user_notes usage
2. **Catalog Dependencies**: List every component that needs updates
3. **Risk Assessment**: Identify high-risk changes

### **Phase 2 (BLOCKING)**: Schema and Logic Migration
1. **Database Migration**: Create new tables and migrate data safely
2. **Console Scripts**: Update all background processing
3. **Jobs and Workers**: Update all queue processing
4. **Book Detail Views**: Update all statistics and displays

### **Phase 3 (IMPORTANT)**: API and Frontend
1. **API Updates**: Modify endpoints to work with new schema
2. **Frontend Updates**: Maintain existing + add new Readwise behavior
3. **Integration Testing**: Ensure everything works together

### **Phase 4 (ENHANCEMENT)**: Polish and Optimization
1. **Performance Tuning**: Optimize queries and rendering
2. **UX Improvements**: Perfect the Readwise-like interaction
3. **Documentation**: Update system documentation

---

## Critical Success Criteria

### **Must Have (Blocking)**:
1. **Zero Data Loss**: All existing notes and highlights preserved
2. **All Systems Working**: Console scripts, jobs, book views, imports, exports all function
3. **Statistics Accurate**: All counts and calculations remain correct
4. **Migration Reliable**: Safe rollback capability
5. **Performance Maintained**: No significant slowdown

### **Should Have (Important)**:
1. **Readwise Behavior**: Text selection creates highlights immediately  
2. **Note Management**: Return saves, empty deletes note not highlight
3. **System Integration**: All components work seamlessly together

### **Could Have (Nice to Have)**:
1. **Performance Improvements**: Faster than current implementation
2. **Enhanced Features**: Additional Readwise-like capabilities

This comprehensive plan ensures that every part of the system that touches notes or highlights is properly updated to work with the new separated schema while maintaining all existing functionality.