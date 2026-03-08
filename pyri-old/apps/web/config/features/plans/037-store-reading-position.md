# Feature 037: Store Reading Position in Database

## Overview
Move reading position data from browser localStorage to database storage, enabling cross-device synchronization and persistent reading position tracking.

## Current Implementation Analysis
Currently, reading position is stored in localStorage with the following structure:
```javascript
{
    bookId: number,
    chapter: number,
    scrollY: number,         // Absolute scroll position (fallback)
    relativePosition: number, // Position within chapter (0-1)
    timestamp: number,        // Last saved timestamp
    loadedChapters: array     // Currently loaded chapters
}
```

The data is:
- Saved on scroll events and chapter changes (ProgressTracker.js:721-752)
- Restored when opening a book (ProgressTracker.js:755-805)
- Lost when clearing browser data or switching devices

## Database Schema Changes

Add columns to the existing `user_reading_progress` table:
```sql
ALTER TABLE user_reading_progress 
ADD COLUMN reading_position JSON DEFAULT NULL COMMENT 'Stores detailed reading position data',
ADD COLUMN last_position_update TIMESTAMP NULL DEFAULT NULL COMMENT 'When position was last updated';
```

The JSON column will store:
```json
{
    "chapter": 1,
    "scrollY": 1234,
    "relativePosition": 0.456,
    "loadedChapters": [1, 2, 3],
    "viewportHeight": 800,
    "chapterHeight": 5000
}
```

## API Changes

### 1. Update existing `update_progress` action
Modify `/api/reading-interface---.php` to accept position data:

```php
case 'update_progress':
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Extract position data if provided
    $positionData = null;
    if (isset($input['reading_position'])) {
        $positionData = $input['reading_position'];
        unset($input['reading_position']); // Remove from main progress data
    }
    
    $response = updateReadingProgress($userId, $bookId, $input, $positionData);
    break;
```

### 2. Modify updateReadingProgress function
Update the function to handle position data:

```php
function updateReadingProgress($userId, $bookId, $data, $positionData = null) {
    global $dblink;
    
    // ... existing variable extraction ...
    
    // Begin transaction for data consistency
    mysqli_begin_transaction($dblink);
    
    try {
        // Check if progress record exists
        $existingQuery = "SELECT id, total_reading_time_minutes, reading_session_count FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
        $existing = sqlSelect($existingQuery, 'ii', [$userId, $bookId]);
        
        if (empty($existing)) {
            // Build INSERT query with optional position data
            if ($positionData !== null) {
                $insertQuery = "INSERT INTO user_reading_progress 
                               (user_id, book_id, current_page, progress_percentage, current_chapter_id, current_chapter_title, 
                                comprehension_score, engagement_score, reading_speed_wpm, total_reading_time_minutes, 
                                reading_session_count, reading_position, last_position_update, last_read_at) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())";
                
                sqlQuery($insertQuery, 'iidisiddiis', [
                    $userId, $bookId, $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $sessionTimeMinutes,
                    json_encode($positionData)
                ]);
            } else {
                // Use existing INSERT query without position
                // ... existing INSERT code ...
            }
        } else {
            // Build UPDATE query with optional position data
            $newTotalTime = $existing[0]['total_reading_time_minutes'] + $sessionTimeMinutes;
            $newSessionCount = $existing[0]['reading_session_count'] + 1;
            
            if ($positionData !== null) {
                $updateQuery = "UPDATE user_reading_progress 
                               SET current_page = ?, progress_percentage = ?, current_chapter_id = ?, current_chapter_title = ?,
                                   comprehension_score = COALESCE(?, comprehension_score), 
                                   engagement_score = COALESCE(?, engagement_score),
                                   reading_speed_wpm = COALESCE(?, reading_speed_wpm),
                                   total_reading_time_minutes = ?, reading_session_count = ?,
                                   reading_position = ?, last_position_update = NOW(), last_read_at = NOW()
                               WHERE user_id = ? AND book_id = ?";
                
                sqlQuery($updateQuery, 'idisddiiisii', [
                    $currentPage, $progressPercentage, $currentChapterId, $currentChapterTitle,
                    $comprehensionScore, $engagementScore, $readingSpeedWpm, $newTotalTime, $newSessionCount,
                    json_encode($positionData), $userId, $bookId
                ]);
            } else {
                // Use existing UPDATE query without position
                // ... existing UPDATE code ...
            }
        }
        
        // ... rest of existing transaction code ...
    } catch (Exception $e) {
        // ... existing error handling ...
    }
}
```

### 3. Update get_book_info response
Include position data in the response:

```php
case 'get_book_info':
    // ... existing code ...
    $response = [
        'id' => $book['id'],
        'title' => $book['title'],
        'author' => $book['author'],
        'format' => $book['format'],
        'cover_image' => $book['cover_image'],
        'total_pages' => $book['total_pages'],
        'progress' => [
            'current_page' => $progress['current_page'] ?? 0,
            'progress_percentage' => $progress['progress_percentage'] ?? 0.0,
            'current_chapter_id' => $progress['current_chapter_id'] ?? 1,
            'current_chapter_title' => $progress['current_chapter_title'] ?? null,
            'comprehension_score' => $progress['comprehension_score'] ?? 0.0,
            'engagement_score' => $progress['engagement_score'] ?? 0.0,
            'reading_speed_wpm' => $progress['reading_speed_wpm'] ?? 0,
            'notes_count' => $progress['notes_count'] ?? 0,
            'highlights_count' => $progress['highlights_count'] ?? 0,
            'reading_session_count' => $progress['reading_session_count'] ?? 0,
            'total_reading_time_minutes' => $progress['total_reading_time_minutes'] ?? 0,
            'reading_theme_settings' => ($progress && isset($progress['reading_theme_settings'])) ? json_decode($progress['reading_theme_settings'], true) : null,
            'reading_position' => ($progress && isset($progress['reading_position'])) ? json_decode($progress['reading_position'], true) : null,
            'last_position_update' => $progress['last_position_update'] ?? null
        ]
    ];
    break;
```

## OpenAPI Annotation Updates

### 1. Update update_progress schema to include reading_position
In `/openapi/reading-interface---.php`, modify the update_progress schema:

```php
@OA\Schema(
    description="For update_progress action",
    @OA\Property(property="book_id", type="integer", minimum=1),
    @OA\Property(property="current_page", type="integer"),
    @OA\Property(property="progress_percentage", type="number"),
    @OA\Property(property="current_chapter_id", type="integer"),
    @OA\Property(property="current_chapter_title", type="string"),
    @OA\Property(property="comprehension_score", type="number", nullable=true),
    @OA\Property(property="engagement_score", type="number", nullable=true),
    @OA\Property(property="reading_speed_wpm", type="integer", nullable=true),
    @OA\Property(property="session_time_minutes", type="integer"),
    @OA\Property(
        property="reading_position",
        type="object",
        nullable=true,
        description="Optional reading position data",
        @OA\Property(property="chapter", type="integer"),
        @OA\Property(property="scrollY", type="number"),
        @OA\Property(property="relativePosition", type="number", minimum=0, maximum=1),
        @OA\Property(property="loadedChapters", type="array", @OA\Items(type="integer")),
        @OA\Property(property="viewportHeight", type="integer"),
        @OA\Property(property="chapterHeight", type="integer")
    )
)
```

### 2. Create proper response schema for get_book_info
Add a dedicated schema definition for the book info response:

```php
/**
 * @OA\Schema(
 *     schema="BookInfoResponse",
 *     @OA\Property(property="id", type="integer"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="author", type="string"),
 *     @OA\Property(property="format", type="string"),
 *     @OA\Property(property="cover_image", type="string", nullable=true),
 *     @OA\Property(property="total_pages", type="integer"),
 *     @OA\Property(
 *         property="progress",
 *         type="object",
 *         @OA\Property(property="current_page", type="integer"),
 *         @OA\Property(property="progress_percentage", type="number"),
 *         @OA\Property(property="current_chapter_id", type="integer"),
 *         @OA\Property(property="current_chapter_title", type="string", nullable=true),
 *         @OA\Property(property="comprehension_score", type="number"),
 *         @OA\Property(property="engagement_score", type="number"),
 *         @OA\Property(property="reading_speed_wpm", type="integer"),
 *         @OA\Property(property="notes_count", type="integer"),
 *         @OA\Property(property="highlights_count", type="integer"),
 *         @OA\Property(property="reading_session_count", type="integer"),
 *         @OA\Property(property="total_reading_time_minutes", type="integer"),
 *         @OA\Property(property="reading_theme_settings", type="object", nullable=true),
 *         @OA\Property(
 *             property="reading_position",
 *             type="object",
 *             nullable=true,
 *             @OA\Property(property="chapter", type="integer"),
 *             @OA\Property(property="scrollY", type="number"),
 *             @OA\Property(property="relativePosition", type="number"),
 *             @OA\Property(property="loadedChapters", type="array", @OA\Items(type="integer")),
 *             @OA\Property(property="viewportHeight", type="integer"),
 *             @OA\Property(property="chapterHeight", type="integer")
 *         ),
 *         @OA\Property(property="last_position_update", type="string", format="date-time", nullable=true)
 *     )
 * )
 */
```

Then update the response reference for get_book_info action to use this schema.

### 3. Regenerate API client after annotations
After updating OpenAPI annotations:
```bash
npm run build-client
```

## Frontend Changes

### 1. Modify ProgressTracker.js

#### saveReadingPosition method
```javascript
async saveReadingPosition() {
    if (!this.positionRestorationComplete) {
        return;
    }
    
    const chapterContainer = document.getElementById(`chapter-${this.readingInterface.currentChapter}`);
    let relativePosition = 0;
    
    if (chapterContainer) {
        const containerRect = chapterContainer.getBoundingClientRect();
        const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
        const containerTop = containerRect.top + scrollTop;
        
        const chapterHeight = chapterContainer.offsetHeight;
        const positionInChapter = Math.max(0, scrollTop - containerTop);
        relativePosition = chapterHeight > 0 ? positionInChapter / chapterHeight : 0;
    }
    
    const readingData = {
        chapter: this.readingInterface.currentChapter,
        scrollY: window.scrollY,
        relativePosition: relativePosition,
        loadedChapters: Array.from(this.readingInterface.chapterManager.loadedChapters || []),
        viewportHeight: window.innerHeight,
        chapterHeight: chapterContainer ? chapterContainer.offsetHeight : 0
    };
    
    // Save to localStorage as immediate fallback
    localStorage.setItem(`reading_position_${this.readingInterface.bookId}`, JSON.stringify({
        ...readingData,
        bookId: this.readingInterface.bookId,
        timestamp: Date.now()
    }));
    
    // Save to database via progress update (debounced)
    if (this.savePositionTimeout) {
        clearTimeout(this.savePositionTimeout);
    }
    
    this.savePositionTimeout = setTimeout(async () => {
        try {
            // Use OpenAPI client to update progress with position data
            const readingApi = new window.PyriAPIClient.ReadingApi(window.PyriAPIClient.ApiClient.instance);
            
            const progressData = {
                book_id: this.readingInterface.bookId,
                current_page: this.readingInterface.currentChapter,
                progress_percentage: this.calculateOverallProgress(),
                current_chapter_id: this.readingInterface.currentChapter,
                current_chapter_title: this.getChapterTitle(this.readingInterface.currentChapter),
                session_time_minutes: Math.floor(this.sessionTimeSeconds / 60),
                reading_position: readingData
            };
            
            await readingApi.updateProgress(progressData);
        } catch (error) {
            console.warn('Failed to save position to server:', error);
        }
    }, 3000); // Debounce 3 seconds
}
```

#### Modify updateProgress method to accept position data
```javascript
async updateProgress(additionalData = {}) {
    try {
        const currentChapter = this.readingInterface.currentChapter;
        const progressPercentage = this.calculateOverallProgress();
        
        const progressData = {
            book_id: this.readingInterface.bookId,
            current_page: currentChapter,
            progress_percentage: progressPercentage,
            current_chapter_id: currentChapter,
            current_chapter_title: this.getChapterTitle(currentChapter),
            session_time_minutes: Math.floor(this.sessionTimeSeconds / 60),
            ...additionalData // Include any additional data like reading_position
        };
        
        // Use OpenAPI client
        const readingApi = new window.PyriAPIClient.ReadingApi(window.PyriAPIClient.ApiClient.instance);
        const response = await readingApi.updateProgress(progressData);
        
        return response;
    } catch (error) {
        console.error('Error updating progress:', error);
        throw error;
    }
}
```

#### restoreReadingPosition method
```javascript
async restoreReadingPosition() {
    try {
        // Try to get position from API first
        let readingData = null;
        let fromServer = false;
        
        try {
            // Use OpenAPI client to get book info
            const readingApi = new window.PyriAPIClient.ReadingApi(window.PyriAPIClient.ApiClient.instance);
            const bookInfo = await readingApi.getBookInfo(this.readingInterface.bookId);
            
            if (bookInfo.progress?.reading_position) {
                readingData = {
                    ...bookInfo.progress.reading_position,
                    bookId: this.readingInterface.bookId,
                    timestamp: bookInfo.progress.last_position_update ? 
                        new Date(bookInfo.progress.last_position_update).getTime() : Date.now()
                };
                fromServer = true;
            }
        } catch (apiError) {
            console.warn('Failed to get position from server:', apiError);
        }
        
        // Fallback to localStorage if API fails or no server data
        if (!readingData) {
            const savedData = localStorage.getItem(`reading_position_${this.readingInterface.bookId}`);
            if (savedData) {
                readingData = JSON.parse(savedData);
            }
        }
        
        if (!readingData) {
            this.positionRestorationComplete = true;
            return;
        }
        
        // Check if position is recent (within 7 days for server data, 24 hours for local)
        const maxAge = fromServer ? 7 * 24 * 60 * 60 * 1000 : 24 * 60 * 60 * 1000;
        const isRecent = Date.now() - readingData.timestamp < maxAge;
        
        if (!isRecent) {
            this.positionRestorationComplete = true;
            return;
        }
        
        // Restore position
        if (readingData.chapter !== this.readingInterface.currentChapter) {
            await this.readingInterface.chapterManager.loadChapterWithInfiniteScroll(readingData.chapter);
            this.readingInterface.currentChapter = readingData.chapter;
        }
        
        await new Promise(resolve => setTimeout(resolve, 500));
        
        const chapterContainer = document.getElementById(`chapter-${readingData.chapter}`);
        if (chapterContainer && readingData.relativePosition !== undefined) {
            const containerRect = chapterContainer.getBoundingClientRect();
            const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
            const containerTop = containerRect.top + scrollTop;
            
            const chapterHeight = chapterContainer.offsetHeight;
            const targetScrollPosition = containerTop + (chapterHeight * readingData.relativePosition);
            
            window.scrollTo(0, targetScrollPosition);
        } else if (readingData.scrollY) {
            // Fallback to absolute position
            window.scrollTo(0, readingData.scrollY);
        }
        
    } catch (error) {
        console.error('Error restoring reading position:', error);
    } finally {
        this.positionRestorationComplete = true;
    }
}
```

### 2. Update OpenAPI Client Methods

After regenerating the client, the new methods will be available:
- `readingApi.updateProgress(progressData)` - Will accept the reading_position field
- `readingApi.getBookInfo(bookId)` - Will return the reading_position in progress

## Migration Strategy

1. **Phase 1: Database Changes**
   - Create and run migration to add columns
   - Deploy API changes with backward compatibility

2. **Phase 2: Frontend Dual-Save**
   - Deploy frontend that saves to both localStorage and database
   - Reads from database first, falls back to localStorage
   - This ensures no data loss during transition

3. **Phase 3: Cleanup (Optional, after 30 days)**
   - Remove localStorage fallback code
   - Keep only database storage

## Benefits

1. **Cross-device synchronization**: Resume reading on any device
2. **Persistent storage**: Position survives browser data clearing
3. **Better analytics**: Track reading patterns across sessions
4. **Reduced client storage**: Less localStorage usage
5. **Server-side control**: Can adjust retention policies

## Performance Considerations

1. **Debouncing**: Save position updates every 3 seconds, not on every scroll
2. **Batch updates**: Position saves are combined with progress updates
3. **Compression**: JSON column in MySQL automatically compresses data
4. **Caching**: Frontend caches position until next save
5. **Fallback**: localStorage ensures functionality if API is unavailable

## Testing Requirements

1. **Position accuracy**: Verify position restoration is pixel-perfect
2. **Cross-device**: Test syncing between different devices
3. **Offline handling**: Ensure graceful degradation when offline
4. **Performance**: Monitor API response times under load
5. **Migration**: Test data migration from localStorage to database

## Security Considerations

1. **User isolation**: Ensure users can only access their own position data
2. **Rate limiting**: Prevent abuse of progress update endpoint
3. **Validation**: Validate position data structure before saving
4. **Sanitization**: Clean any user input in position data

## Implementation Order

1. Create database migration (add columns)
2. Update OpenAPI annotations  
3. Regenerate API client (`npm run build-client`)
4. Update API endpoints with backward compatibility
5. Modify frontend to use dual storage with OpenAPI client
6. Test thoroughly
7. Deploy in phases
8. Monitor for issues
9. Remove localStorage dependency (after stability confirmed)