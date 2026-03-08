# Feature 038: Writing Workspace Outline Persistence - Progress Checklist

**Status**: Phase 1 & 2 Complete  
**Started**: 2025-08-30  
**Target Completion**: 2025-08-30 (Phase 1 & 2 Complete)

## Phase 1: Database Migration and API ✅

### Database Schema
- [x] Create migration file `20250830_add_writing_project_outlines_table.php`
- [x] Implement `writing_project_outlines` table structure
- [x] Add foreign key constraints to `writing_projects`
- [x] Add appropriate indexes for performance
- [x] Test migration up/down with MCP MySQL
- [x] Verify soft delete functionality with `deleted_at` column

### API Implementation
- [x] Created `api/writing-workspace---outline.php` with outline endpoints:
  - [x] `GET ?action=get_outline&project_id=X`
  - [x] `POST ?action=save_outline&project_id=X`  
  - [x] `PUT ?action=update_outline_item&project_id=X&item_id=Y`
  - [x] `DELETE ?action=delete_outline_item&project_id=X&item_id=Y`
- [x] Implement transaction safety using `executeInTransaction()`
- [x] Add proper error handling and logging with `flog()`
- [x] Add user authentication and authorization checks
- [x] Test all API endpoints with curl/MCP

### OpenAPI Annotations (CRITICAL)
- [x] Create `openapi/writing-workspace---outline.php` annotation file
- [x] Define OutlineItem schema with all properties
- [x] Define OutlineCollection schema for arrays
- [x] Define OutlineRequest schema for POST/PUT operations
- [x] Define error response schemas
- [x] Use correct path format: `/writing-workspace---outline` (NO `/api` prefix)
- [x] Validate all endpoint documentation

### API Client Regeneration (MANDATORY)
- [x] Regenerate OpenAPI spec: `php api/openapi-spec.php > api/openapi-spec.yaml`
- [x] Generate JavaScript client: `npx @openapitools/openapi-generator-cli generate...`
- [x] Run client build: `npm run build-client`
- [x] Verify generated client methods exist and work
- [x] Test API client singleton usage with authentication

## Phase 2: Frontend Integration ✅

### WritingWorkspaceOutline.js Enhancements
- [x] Add API client initialization with singleton pattern
- [x] Implement `loadOutlineFromDatabase(projectId)` method
- [x] Implement `saveOutlineToDatabase(outline, projectId)` method
- [x] Add debounced auto-save functionality (3 second delay)
- [x] Implement smart merge logic for auto-generated vs manual items
- [x] Update `updateOutlineFromContent()` to handle persistence
- [x] Modify `renderOutline()` to show persistence status

### State Management Updates
- [x] Add outline persistence state tracking
- [x] Track dirty/clean state for auto-save triggers
- [x] Handle API loading/error states
- [x] Add offline/online sync detection
- [x] Implement conflict resolution for concurrent edits

### Event System Integration
- [x] Added `OUTLINE_LOADED` events when loaded from database
- [x] Added `OUTLINE_SAVED` events when successfully persisted
- [x] Added `OUTLINE_SYNC_ERROR` events for API failures
- [x] Updated existing `OUTLINE_UPDATED` event handling
- [x] Added new events to WritingWorkspaceEvents in EventBus.js

## Phase 3: Enhanced Features ✅❌

### Manual Outline Management
- [ ] Add "Add Item" button to outline pane UI
- [ ] Implement outline item creation modal/form
- [ ] Add delete buttons to outline items
- [ ] Add edit-in-place functionality for titles/descriptions
- [ ] Implement drag-and-drop reordering of outline items
- [ ] Add outline item type selection (introduction, conclusion, etc.)

### Smart Auto-Generation
- [ ] Preserve manual items when auto-generating from headings
- [ ] Implement merge strategies (replace, merge, auto_generated_only)
- [ ] Add user preferences for auto-generation behavior
- [ ] Detect and handle heading changes that affect existing outline items
- [ ] Add content linking between outline items and document sections

### UI/UX Improvements
- [ ] Add persistence status indicators (saved/saving/error)
- [ ] Add outline item action menus
- [ ] Implement outline search/filter functionality
- [ ] Add outline export options
- [ ] Add outline templates for different document types

## Testing Requirements ✅❌

### Database Testing
- [ ] Test migration on fresh database
- [ ] Test migration rollback functionality  
- [ ] Verify foreign key cascade deletes work correctly
- [ ] Test unique constraint on `project_id + outline_item_id`
- [ ] Test soft delete functionality
- [ ] Performance test with large outline datasets

### API Testing
- [ ] Test all CRUD operations with proper authentication
- [ ] Test transaction safety with simulated failures
- [ ] Test user authorization (users can only access own outlines)
- [ ] Test API error handling and response formats
- [ ] Test concurrent outline modifications
- [ ] Load test API endpoints for performance

### Frontend Testing with MCP Puppeteer
- [ ] Test outline persistence across page refresh
- [ ] Test outline loading on project open
- [ ] Test auto-save functionality during typing
- [ ] Test manual outline item creation/deletion
- [ ] Test drag-and-drop reordering
- [ ] Check for JavaScript console errors during all operations
- [ ] Test offline/online sync behavior
- [ ] Test API error handling in UI

### Integration Testing
- [ ] Test outline data in project versions
- [ ] Test outline behavior during project duplication
- [ ] Test outline sync across multiple browser tabs
- [ ] Test outline integration with document content changes
- [ ] Test performance with large documents and outlines

## Deployment Checklist ✅❌

### Pre-deployment
- [ ] Code review completed
- [ ] All tests passing
- [ ] Database migration tested on staging
- [ ] API client regeneration verified
- [ ] Performance testing completed
- [ ] Security review completed

### Deployment
- [ ] Deploy database migration
- [ ] Deploy API changes
- [ ] Deploy frontend changes
- [ ] Deploy OpenAPI annotations and regenerated client
- [ ] Verify deployment in staging environment
- [ ] Monitor for errors after deployment

### Post-deployment
- [ ] Monitor outline API performance metrics
- [ ] Monitor database query performance
- [ ] Check error logs for issues
- [ ] Verify user feedback on outline functionality
- [ ] Monitor outline usage analytics

## Success Metrics ✅❌

### Performance Metrics
- [ ] Outline loading time < 500ms
- [ ] Auto-save response time < 300ms
- [ ] Zero data loss during outline operations
- [ ] < 1% API error rate

### User Experience Metrics
- [ ] Outline data survives page refresh (100% success rate)
- [ ] Seamless transition between auto and manual outline management
- [ ] No JavaScript console errors during outline operations
- [ ] Positive user feedback on outline persistence

### Technical Metrics
- [ ] 100% API test coverage for outline endpoints
- [ ] Generated API client matches actual API behavior
- [ ] Transaction safety compliance (Feature 036)
- [ ] OpenAPI documentation completeness

## Notes and Issues

### Known Issues
- [ ] Issue #1: [Description]
- [ ] Issue #2: [Description]

### Development Notes
- Remember to use `executeInTransaction()` for all multi-step database operations
- Always use `PyriAPIClient.ApiClient.instance` for authenticated API calls  
- Test with multiple users to verify proper data isolation
- Consider outline data size limits for large documents

### Dependencies Status
- [ ] Feature 036 (Transaction Safety): ✅ Available
- [ ] Feature 021 (Writing Workspace): ✅ Available  
- [ ] JWT Authentication: ✅ Available
- [ ] OpenAPI Infrastructure: ✅ Available

---

**Last Updated**: 2025-08-30  
**Updated By**: Claude Code  
**Next Review**: TBD