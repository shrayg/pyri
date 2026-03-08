# Feature 047: Book Reparse Fix - User Books

## Status: ✅ COMPLETED

## Implementation Date
2025-10-07

## Problem Statement
When a user attempted to upload a book that already existed in the system for another user, the upload was blocked entirely. The book would not be added to their library, even though they should be allowed to have access to the same book.

## Root Cause
The issue had two parts:
1. The upload endpoint only checked if the current user already had the book, but didn't handle the case where the book exists for another user
2. Duplicate detection used user-provided metadata (title/author from form), which could be inaccurate (e.g., filename instead of actual title)

## Solution Implemented

### Changes Made

1. **EPUB Metadata Extraction** ([api/library---.php:208-231](../../api/library---.php#L208-L231))
   - **Critical Fix**: For EPUB files, extract metadata from uploaded file BEFORE duplicate checking
   - Uses `RobustEpubParser::extractMetadataFromFile()` on the temporary upload file
   - Replaces user-provided title/author with extracted metadata for accurate matching
   - Prevents false negatives when user provides incorrect metadata (e.g., "milton-friedman" vs "Milton Friedman")
   - Falls back to user-provided values if extraction fails
   - Logs extracted metadata for debugging: `"Extracted metadata for duplicate check - Title: '$title', Author: '$author'"`
   - **New Method**: Added `extractMetadataFromFile()` to RobustEpubParser for lightweight metadata extraction

2. **Modified Upload Logic** ([api/library---.php:277-322](../../api/library---.php#L277-L322))
   - Added system-wide book check using extracted metadata
   - Query: `SELECT id, title, file_path FROM books WHERE LOWER(TRIM(title)) = LOWER(TRIM(?)) AND LOWER(TRIM(author)) = LOWER(TRIM(?)) AND deleted_at IS NULL`
   - If book exists in system, creates `user_book_access` record instead of uploading duplicate

3. **User Access Creation & Microservice Sync**
   - When existing book is found, transaction creates access record with `access_type = 'owner'`
   - User receives immediate access to already-parsed book content
   - **Atomically** syncs with microservice using `BooksApi::booksAddPost()` - book already has embeddings
   - Microservice call wrapped in try-catch to not fail transaction if microservice is temporarily unavailable

4. **Maintained Existing Checks**
   - User's own active books check (prevents re-adding)
   - Soft-deleted books restoration (reuses deleted books)
   - Only uploads new file if book doesn't exist anywhere in system

### Benefits

1. **No Duplicate Files**: Saves storage space by reusing existing book files
2. **No Duplicate Parsing**: Users get instant access to already-parsed content
3. **Faster Upload**: No file upload or parsing required when book exists
4. **Consistent Data**: Single source of truth for each book's content
5. **User-Scoped Duplicate Prevention**: BookContentParser.php checkForDuplicates only removes duplicates for same user (lines 677, 685)

## Technical Details

### Upload Flow (When Book Exists for Another User)

```
1. User uploads EPUB file with title/author
2. Extract metadata from EPUB (title, author) to ensure accuracy
3. Check: Does user already have this book? → No
4. Check: Does user have soft-deleted version? → No
5. Check: Does book exist for another user (using extracted metadata)? → YES
6. Action: Create user_book_access record for existing book
7. Queue: Add user book job for microservice sync
8. Response: "Book added to your library" with reused_existing flag
```

### Why Metadata Extraction is Critical

**Problem Example:**
- User 18 uploads "Milton Friedman" by Jennifer Burns (book ID 15)
- User 1 later uploads the SAME file but form has "milton-friedman" (hyphens/lowercase)
- Without extraction: "milton-friedman" ≠ "Milton Friedman" → duplicate created (book ID 33)
- With extraction: EPUB metadata shows "Milton Friedman" → match found → reuses book 15

**Solution:**
- Extract metadata directly from EPUB file before any duplicate checks
- Use extracted metadata (accurate) instead of user input (potentially inaccurate)
- Only applies to EPUB format (others use user-provided metadata)

### Database Operations

**Before Fix:**
- Would attempt to INSERT new row in `books` table
- Would fail or create duplicate book entries

**After Fix:**
```sql
-- Reuse existing book
INSERT INTO user_book_access (user_id, book_id, access_type, created_at)
VALUES (?, ?, 'owner', NOW())
```

### Transaction Safety
- All database operations wrapped in transaction
- Rollback on failure ensures data consistency
- Follows Feature 036 transaction safety requirements

## Testing Scenarios

1. ✅ User A uploads "Book X" → New book created
2. ✅ User B uploads "Book X" → Access granted to existing book (no duplicate)
3. ✅ User B already has "Book X" → Prevented with appropriate message
4. ✅ User has soft-deleted "Book X" → Restored instead of re-uploading

## Files Modified

1. `/var/www/html/api/library---.php`
   - Lines 208-231: EPUB metadata extraction before duplicate checking
   - Lines 277-322: System-wide book existence check and reuse logic with user_book_access creation

2. `/var/www/html/components/parsers/robust/RobustEpubParser.php`
   - Lines 55-74: New public method `extractMetadataFromFile()` for lightweight metadata extraction
   - Lines 83-128: New private method `extractMetadataFromStructure()` for OPF parsing
   - Allows metadata extraction without full book parsing

3. `/var/www/html/components/BookContentParser.php` (lines 677, 685)
   - Updated checkForDuplicates to filter by uploaded_by (user-scoped)
   - Prevents removing duplicates across different users

## Response Format

### When Book Reused
```json
{
  "success": true,
  "message": "Book added to your library: \"Book Title\"",
  "data": {
    "book_id": 123,
    "reused_existing": true
  }
}
```

## Logging
- Info level: User access granted to existing book
- Debug level: Queue job creation for microservice sync
- Error level: Transaction failures with rollback

## Related Features
- Feature 036: Transaction Safety Requirements
- Feature 043: Soft Delete for Books
- Feature 025: Vector Database Book Parser

## Notes
- No migration needed (uses existing schema)
- Backward compatible with existing upload flow
- Uploaded file is never processed if book exists
- Works seamlessly with soft-delete restoration
