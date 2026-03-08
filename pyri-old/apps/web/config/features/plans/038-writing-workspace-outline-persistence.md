# Feature 038: Writing Workspace Outline Persistence

## Problem Statement
The writing workspace currently generates outlines dynamically from heading elements (h1-h6) in the document content, but this outline data is lost on page refresh. Users need persistent outline storage that survives browser sessions and allows for manual outline management beyond just auto-generated headings.

## Current Implementation Analysis

### Frontend Outline System (WritingWorkspaceOutline.js)
- **Auto-generation**: Extracts headings from HTML content using `extractHeadingsFromContent()`
- **Data structure**: Each outline item has `id`, `title`, `desc`, `level`, `type` properties
- **Classification**: Auto-classifies headings as 'introduction', 'conclusion', 'methodology', etc.
- **State management**: Uses `StateManager` for session-only persistence
- **Event system**: Emits `OUTLINE_UPDATED` events when content changes

### Current Data Flow
1. User adds headings (h1-h6) to document content
2. `WritingWorkspaceOutline.updateOutlineFromContent()` extracts headings
3. Outline items populated in left pane
4. **Problem**: Data only exists in browser memory/session

## Database Schema Design

### New Table: `writing_project_outlines`
```sql
CREATE TABLE IF NOT EXISTS `writing_project_outlines` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `project_id` INT(11) NOT NULL,
    `outline_item_id` VARCHAR(100) NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `description` TEXT NULL,
    `level` TINYINT NOT NULL DEFAULT 1,
    `type` ENUM('introduction', 'background', 'methodology', 'results', 'discussion', 'conclusion', 'content', 'custom') NOT NULL DEFAULT 'content',
    `sort_order` INT(11) NOT NULL DEFAULT 0,
    `is_auto_generated` BOOLEAN NOT NULL DEFAULT FALSE,
    `content_selector` VARCHAR(255) NULL COMMENT 'CSS selector or position info for linked content',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `deleted_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    FOREIGN KEY (`project_id`) REFERENCES `writing_projects`(`id`) ON DELETE CASCADE,
    INDEX `idx_outline_project_id` (`project_id`),
    INDEX `idx_outline_sort_order` (`sort_order`),
    INDEX `idx_outline_type` (`type`),
    INDEX `idx_outline_deleted_at` (`deleted_at`),
    UNIQUE KEY `unique_project_outline_item` (`project_id`, `outline_item_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### Integration with Existing Tables
- **Primary**: Links to `writing_projects.id`
- **Soft delete**: Uses `deleted_at` column for consistency with existing tables
- **Versioning**: Integrates with existing `writing_project_versions` table

## Implementation Plan

### Phase 1: Database Migration and API
1. **Create migration** for `writing_project_outlines` table
2. **API endpoints** in `api/writing-workspace---.php`:
   - `GET /api/writing-workspace---?action=get_outline&project_id=X`
   - `POST /api/writing-workspace---?action=save_outline&project_id=X`
   - `PUT /api/writing-workspace---?action=update_outline_item&project_id=X&item_id=Y`
   - `DELETE /api/writing-workspace---?action=delete_outline_item&project_id=X&item_id=Y`

3. **OpenAPI Annotations** in `openapi/writing-workspace---.php`:
   - **CRITICAL**: Create OpenAPI annotation file for all outline endpoints
   - **Path format**: Use `/writing-workspace---` (WITHOUT `/api` prefix)
   - **Schema definitions**: Define OutlineItem, OutlineCollection, OutlineRequest schemas
   - **Response schemas**: Include success/error response formats

4. **API Client Regeneration**:
   - **CRITICAL**: After adding OpenAPI annotations, ALWAYS regenerate client:
   ```bash
   php api/openapi-spec.php > api/openapi-spec.yaml
   npx @openapitools/openapi-generator-cli generate -i api/openapi-spec.yaml -g javascript -o s3/assets/js/open-api/generated/pyri.api --additional-properties=usePromises=true
   npm run build-client
   ```

### Phase 2: Frontend Integration
1. **Modify WritingWorkspaceOutline.js**:
   - Add API persistence methods using `PyriAPIClient.WritingWorkspaceApi(PyriAPIClient.ApiClient.instance)`
   - Load outline from database on initialization
   - Auto-save outline changes with debouncing
   - Handle both auto-generated and manual outline items

2. **State management updates**:
   - Track outline persistence status
   - Handle offline/online sync
   - Conflict resolution for concurrent edits

### Phase 3: Enhanced Features
1. **Manual outline management**:
   - Add/remove outline items manually
   - Drag-and-drop reordering
   - Rich text descriptions

2. **Smart outline generation**:
   - Preserve manual items when auto-generating
   - Merge auto-generated with manual items
   - User preferences for auto-generation behavior

## Technical Requirements

### OpenAPI Schema Definitions
```yaml
# In openapi/writing-workspace---.php
OutlineItem:
  type: object
  properties:
    id:
      type: string
    title:
      type: string
    description:
      type: string
    level:
      type: integer
      minimum: 1
      maximum: 6
    type:
      type: string
      enum: [introduction, background, methodology, results, discussion, conclusion, content, custom]
    sort_order:
      type: integer
    is_auto_generated:
      type: boolean
    content_selector:
      type: string
```

### API Design
```php
// GET outline data
{
    "outline": [
        {
            "id": "intro",
            "title": "Introduction", 
            "description": "Opening section with thesis statement",
            "level": 1,
            "type": "introduction",
            "sort_order": 0,
            "is_auto_generated": true,
            "content_selector": "#heading-0"
        }
    ],
    "last_updated": "2025-08-30T10:30:00Z"
}

// POST save outline
{
    "outline": [...], // Complete outline array
    "merge_mode": "replace|merge|auto_generated_only"
}
```

### Frontend Changes
```javascript
// WritingWorkspaceOutline.js enhancements
class WritingWorkspaceOutline {
    constructor(eventBus, stateManager) {
        // Initialize API client with singleton
        this.apiClient = new PyriAPIClient.WritingWorkspaceApi(PyriAPIClient.ApiClient.instance);
    }
    
    async loadOutlineFromDatabase(projectId) {
        // Load persisted outline data using generated API client
        const response = await this.apiClient.getOutline(projectId);
        return response.outline;
    }
    
    async saveOutlineToDatabase(outline, projectId) {
        // Persist outline with transaction safety using API client
        return await this.apiClient.saveOutline({
            outline: outline,
            merge_mode: 'merge'
        }, projectId);
    }
    
    mergeAutoGeneratedWithPersisted(autoGenerated, persisted) {
        // Smart merge logic
    }
}
```

### Integration Points
1. **WritingWorkspaceController**: Handle project loading/saving
2. **StateManager**: Track persistence status and changes  
3. **EventBus**: Outline sync events across modules
4. **Version control**: Include outline in project versions

## Testing Strategy

### Database Testing
- **Migration testing**: Test up/down migrations with MCP MySQL
- **Foreign key constraints**: Verify cascade deletes
- **Unique constraints**: Test project/outline_item_id uniqueness

### API Testing  
- **CRUD operations**: Test all outline API endpoints with curl/MCP
- **Transaction safety**: Ensure atomicity of outline updates (Feature 036 compliance)
- **Authentication**: Verify user can only access own project outlines
- **OpenAPI validation**: Test generated client methods work correctly

### Frontend Testing
- **Puppeteer tests**: Verify outline persistence across page refreshes
- **Console errors**: Check for JavaScript errors during outline operations using MCP Puppeteer
- **API client testing**: Verify generated client integration works
- **User workflows**: Test manual outline creation and auto-generation

### Integration Testing
- **Project lifecycle**: Outline behavior during project create/load/save
- **Version integration**: Outline data in project versions
- **Conflict resolution**: Concurrent outline edits
- **Client-API consistency**: Verify OpenAPI client matches actual API behavior

## Critical Implementation Notes

### OpenAPI Requirements (MANDATORY)
1. **Annotation location**: `openapi/writing-workspace---.php` (separate from API logic)
2. **Path consistency**: Use `/writing-workspace---` paths (NO `/api` prefix)
3. **Client regeneration**: ALWAYS run `npm run build-client` after annotation changes
4. **Singleton usage**: ALWAYS use `PyriAPIClient.ApiClient.instance` for authentication
5. **Schema validation**: Define complete request/response schemas

### Transaction Safety (MANDATORY)
- All outline database operations MUST use `executeInTransaction()` from `api/shared/transaction_helpers.php`
- Multi-step operations (save outline + update project timestamp) require transaction wrapping
- Error handling with proper rollback on failure

## Success Criteria
1. **Persistence**: Outline data survives page refresh and browser restart
2. **Performance**: Outline loading/saving under 500ms
3. **Reliability**: Zero data loss during outline operations  
4. **API consistency**: Generated client matches actual API behavior
5. **User experience**: Seamless transition between auto and manual outline management
6. **OpenAPI compliance**: All endpoints properly documented and client-accessible

## Rollout Plan
1. **Development**: Implement in feature branch with comprehensive tests
2. **API annotations**: Create OpenAPI annotations before frontend work
3. **Client regeneration**: Regenerate and test API client integration
4. **Staging**: Deploy to staging with existing project migration
5. **Production**: Gradual rollout with feature flag control
6. **Monitoring**: Track outline usage and performance metrics

## Dependencies
- **Transaction safety**: Requires Feature 036 implementation
- **Writing workspace**: Builds on existing Feature 021 infrastructure
- **API authentication**: Uses existing JWT token system  
- **Database migrations**: Uses Phinx migration system
- **OpenAPI infrastructure**: Uses existing OpenAPI generation pipeline