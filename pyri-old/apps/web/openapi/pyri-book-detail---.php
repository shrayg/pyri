<?php

use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/pyri-book-detail---",
 *     operationId="pyriBookDetailGet",
 *     tags={"Reading"},
 *     summary="Get detailed book information with user progress",
 *     description="Retrieve comprehensive book details including reading progress, notes, highlights, derived summaries, and metadata for a specific book. User must have access to the book.",
 *     @OA\Parameter(
 *         name="book_id",
 *         in="query",
 *         required=true,
 *         description="ID of the book to retrieve details for",
 *         @OA\Schema(type="integer", minimum=1, example=16)
 *     ),
 *     @OA\Parameter(
 *         name="notes_limit",
 *         in="query",
 *         required=false,
 *         description="Maximum number of permanent notes to return (default: 6)",
 *         @OA\Schema(type="integer", minimum=1, maximum=50, example=6)
 *     ),
 *     @OA\Parameter(
 *         name="show_all_notes",
 *         in="query",
 *         required=false,
 *         description="Whether to show all permanent notes (overrides notes_limit)",
 *         @OA\Schema(type="string", enum={"true", "false"}, example="false")
 *     ),
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=false,
 *         description="Optional action to perform. Use 'get_import_status' to check annotation import status.",
 *         @OA\Schema(type="string", enum={"get_import_status"}, example="get_import_status")
 *     ),
 *     @OA\Parameter(
 *         name="import_id",
 *         in="query",
 *         required=false,
 *         description="Import ID to check status for. Required when action is 'get_import_status'.",
 *         @OA\Schema(type="integer", minimum=1, example=42)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book details retrieved successfully, or import status if action=get_import_status",
 *         @OA\JsonContent(ref="#/components/schemas/PyriBookDetailGet200Response")
 *     ),
 *     @OA\Response(response=400, description="Bad request", @OA\JsonContent(@OA\Property(property="error", type="string", example="book_id parameter is required"))),
 *     @OA\Response(response=401, description="Unauthorized", @OA\JsonContent(@OA\Property(property="error", type="string", example="User authentication required"))),
 *     @OA\Response(response=404, description="Not found", @OA\JsonContent(@OA\Property(property="error", type="string", example="Book not found or access denied"))),
 *     @OA\Response(response=405, description="Method not allowed", @OA\JsonContent(@OA\Property(property="error", type="string", example="Method not allowed"))),
 *     @OA\Response(response=500, description="Internal server error", @OA\JsonContent(@OA\Property(property="error", type="string", example="Database error occurred"))),
 *     security={{"api_key": {}}}
 * )
 */

/**
 * @OA\Schema(
 *   schema="PyriBookDetailGet200Response",
 *   type="object",
 *   @OA\Property(property="success", type="boolean", example=true),
 *   @OA\Property(property="data", ref="#/components/schemas/PyriBookDetailData")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailData",
 *   type="object",
 *   @OA\Property(property="book", ref="#/components/schemas/PyriBookDetailBook"),
 *   @OA\Property(property="progress", ref="#/components/schemas/PyriBookDetailProgress", nullable=true),
 *   @OA\Property(property="recent_notes", type="array", @OA\Items(ref="#/components/schemas/PyriBookDetailRecentNote")),
 *   @OA\Property(property="note_stats", ref="#/components/schemas/PyriBookDetailNoteStats"),
 *   @OA\Property(property="summary", ref="#/components/schemas/PyriBookDetailSummary"),
 *   @OA\Property(property="permanent_notes", type="array", @OA\Items(ref="#/components/schemas/PyriBookDetailPermanentNote")),
 *   @OA\Property(property="permanent_notes_pagination", ref="#/components/schemas/PyriBookDetailPaginationInfo"),
 *   @OA\Property(property="insights", ref="#/components/schemas/PyriBookDetailInsights"),
 *   @OA\Property(property="import_id", type="integer", nullable=true, description="Import job ID (only present when action=get_import_status)"),
 *   @OA\Property(property="status", type="string", enum={"pending","processing","completed","failed"}, nullable=true, description="Import status (only present when action=get_import_status)"),
 *   @OA\Property(property="book_id", type="integer", nullable=true, description="Book ID (only present when action=get_import_status)"),
 *   @OA\Property(property="book_title", type="string", nullable=true, description="Book title (only present when action=get_import_status)"),
 *   @OA\Property(property="imported_count", type="integer", nullable=true, description="Number of imported annotations (only present when action=get_import_status)"),
 *   @OA\Property(property="total_count", type="integer", nullable=true, description="Total annotations processed (only present when action=get_import_status)"),
 *   @OA\Property(property="unmatched_count", type="integer", nullable=true, description="Number of unmatched annotations (only present when action=get_import_status)"),
 *   @OA\Property(property="skipped_duplicates", type="integer", nullable=true, description="Number of duplicate annotations skipped (only present when action=get_import_status)"),
 *   @OA\Property(property="error_message", type="string", nullable=true, description="Error message if import failed (only present when action=get_import_status)"),
 *   @OA\Property(property="started_at", type="string", format="date-time", nullable=true, description="Import start time (only present when action=get_import_status)"),
 *   @OA\Property(property="completed_at", type="string", format="date-time", nullable=true, description="Import completion time (only present when action=get_import_status)"),
 *   @OA\Property(property="created_at", type="string", format="date-time", nullable=true, description="Import creation time (only present when action=get_import_status)")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailBook",
 *   type="object",
 *   @OA\Property(property="id", type="integer", example=16),
 *   @OA\Property(property="title", type="string", example="The Great Gatsby"),
 *   @OA\Property(property="author", type="string", example="F. Scott Fitzgerald"),
 *   @OA\Property(property="isbn", type="string", example="978-0-7432-7356-5", nullable=true),
 *   @OA\Property(property="format", type="string", enum={"EPUB","PDF","TXT","MOBI","AZW3"}, example="EPUB"),
 *   @OA\Property(property="category", type="string", enum={"book","article","pdf"}, example="book"),
 *   @OA\Property(property="cover_image", type="string", example="/covers/book_16.jpg", nullable=true),
 *   @OA\Property(property="rating", type="number", format="float", example=4.2),
 *   @OA\Property(property="total_pages", type="integer", example=180),
 *   @OA\Property(property="file_size", type="string", example="2.4 MB"),
 *   @OA\Property(property="file_size_bytes", type="integer", example=2516582),
 *   @OA\Property(property="description", type="string", example="A classic American novel set in the Jazz Age", nullable=true),
 *   @OA\Property(property="book_type", type="string", enum={"user_uploaded","purchased","public_domain"}, example="public_domain"),
 *   @OA\Property(property="genre", type="string", example="Fiction", nullable=true),
 *   @OA\Property(property="upload_date", type="string", format="date-time", example="2024-01-15T10:30:00Z"),
 *   @OA\Property(property="updated_at", type="string", format="date-time", example="2024-01-15T10:30:00Z"),
 *   @OA\Property(property="table_of_contents", type="array", nullable=true, @OA\Items(type="object", @OA\Property(property="number", type="integer", example=1), @OA\Property(property="title", type="string", example="Chapter 1: The Beginning"), @OA\Property(property="page", type="integer", example=1)))
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailProgress",
 *   type="object",
 *   description="User's reading progress for this book. Null if user hasn't started reading.",
 *   @OA\Property(property="current_page", type="integer", example=45),
 *   @OA\Property(property="progress_percentage", type="number", format="float", example=25.0),
 *   @OA\Property(property="words_read", type="integer", example=12500),
 *   @OA\Property(property="current_chapter_id", type="integer", example=3, nullable=true),
 *   @OA\Property(property="current_chapter_title", type="string", example="Chapter 3: The Party", nullable=true),
 *   @OA\Property(property="comprehension_score", type="number", format="float", example=78.5),
 *   @OA\Property(property="engagement_score", type="number", format="float", example=85.2),
 *   @OA\Property(property="reading_speed_wpm", type="integer", example=250, nullable=true),
 *   @OA\Property(property="notes_count", type="integer", example=8),
 *   @OA\Property(property="highlights_count", type="integer", example=15),
 *   @OA\Property(property="reading_session_count", type="integer", example=5),
 *   @OA\Property(property="total_reading_time_minutes", type="integer", example=180),
 *   @OA\Property(property="total_reading_time_formatted", type="string", example="3h 0m"),
 *   @OA\Property(property="reading_theme_settings", type="object", nullable=true, @OA\Property(property="font_size", type="integer", example=14), @OA\Property(property="font_family", type="string", example="Georgia"), @OA\Property(property="background_color", type="string", example="#ffffff")),
 *   @OA\Property(property="insight_level", type="integer", example=7, nullable=true),
 *   @OA\Property(property="last_read_at", type="string", format="date-time", example="2024-01-20T14:30:00Z", nullable=true),
 *   @OA\Property(property="last_read_relative", type="string", example="15m ago", nullable=true),
 *   @OA\Property(property="created_at", type="string", format="date-time", example="2024-01-15T11:00:00Z"),
 *   @OA\Property(property="updated_at", type="string", format="date-time", example="2024-01-20T14:30:00Z")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailRecentNote",
 *   type="object",
 *   @OA\Property(property="id", type="integer", example=123),
 *   @OA\Property(property="note_type", type="string", enum={"highlight","note","bookmark","quote"}, example="highlight"),
 *   @OA\Property(property="highlight_id", type="integer", example=456, nullable=true, description="ID of the highlight in the highlights table"),
 *   @OA\Property(property="highlight_color", type="string", enum={"yellow","green","blue","purple","orange","pink"}, example="yellow", nullable=true),
 *   @OA\Property(property="chapter_number", type="integer", example=3, nullable=true),
 *   @OA\Property(property="section_number", type="integer", example=2, nullable=true),
 *   @OA\Property(property="page_number", type="integer", example=45, nullable=true),
 *   @OA\Property(property="character_start", type="integer", example=1250, nullable=true),
 *   @OA\Property(property="character_end", type="integer", example=1320, nullable=true),
 *   @OA\Property(property="selected_text", type="string", example="In his blue gardens men and girls came and went like moths", nullable=true),
 *   @OA\Property(property="note_text", type="string", example="Beautiful metaphor about the fleeting nature of the party guests", nullable=true),
 *   @OA\Property(property="before_text", type="string", example="among the whisperings and", nullable=true),
 *   @OA\Property(property="after_text", type="string", example="the champagne and the stars", nullable=true),
 *   @OA\Property(property="created_at", type="string", format="date-time", example="2024-01-20T14:25:00Z"),
 *   @OA\Property(property="updated_at", type="string", format="date-time", example="2024-01-20T14:25:00Z")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailNoteStats",
 *   type="object",
 *   @OA\Property(property="highlight", type="integer", example=15),
 *   @OA\Property(property="note", type="integer", example=8),
 *   @OA\Property(property="bookmark", type="integer", example=3),
 *   @OA\Property(property="quote", type="integer", example=2)
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailSummary",
 *   type="object",
 *   @OA\Property(property="literature_notes_count", type="integer", example=104),
 *   @OA\Property(property="permanent_notes_count", type="integer", example=24),
 *   @OA\Property(property="discussions_count", type="integer", example=12),
 *   @OA\Property(property="total_reading_time_formatted", type="string", example="18.5h")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailInsights",
 *   type="object",
 *   @OA\Property(property="themes", type="array", @OA\Items(ref="#/components/schemas/PyriBookDetailTheme")),
 *   @OA\Property(property="related_books", type="array", description="Related book suggestions (placeholder)", @OA\Items(type="object"))
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailPaginationInfo",
 *   type="object",
 *   description="Pagination information for permanent notes",
 *   @OA\Property(property="showing", type="integer", example=6, description="Number of permanent notes currently displayed"),
 *   @OA\Property(property="total", type="integer", example=9, description="Total number of permanent notes available"),
 *   @OA\Property(property="limit", type="integer", example=6, description="Current limit being applied"),
 *   @OA\Property(property="show_all", type="boolean", example=false, description="Whether all notes are being shown"),
 *   @OA\Property(property="has_more", type="boolean", example=true, description="Whether there are more notes to display")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailPermanentNote",
 *   type="object",
 *   description="PKG knowledge node created from reading this book",
 *   @OA\Property(property="id", type="string", example="4:5ae87e3b-6059-438f-bfe0-0e576e74742a:410", description="Neo4j node ID"),
 *   @OA\Property(property="title", type="string", example="Chapter 99: Test Chapter: Economics Fundamentals"),
 *   @OA\Property(property="icon", type="string", example="📖"),
 *   @OA\Property(property="bloom_level", type="integer", minimum=1, maximum=6, example=1),
 *   @OA\Property(property="bloom_label", type="string", enum={"Remember","Understand","Apply","Analyze","Evaluate","Create"}, example="Remember"),
 *   @OA\Property(property="confidence_score", type="number", format="float", minimum=0, maximum=1, example=0.4),
 *   @OA\Property(property="confidence_percent", type="integer", minimum=0, maximum=100, example=40),
 *   @OA\Property(property="evidence_count", type="integer", example=1),
 *   @OA\Property(property="related_insights_count", type="integer", example=1, description="Number of related insights for this concept"),
 *   @OA\Property(property="insight_description", type="string", example="New concept discovered"),
 *   @OA\Property(property="created_at", type="string", format="date-time", example="2025-08-15T12:25:37Z"),
 *   @OA\Property(property="created_relative", type="string", nullable=true, example=null)
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailTheme",
 *   type="object",
 *   @OA\Property(property="key", type="string", example="monetarism"),
 *   @OA\Property(property="title", type="string", example="Monetarism"),
 *   @OA\Property(property="mastery_level", type="integer", example=4),
 *   @OA\Property(property="mastery_label", type="string", example="Analyzing"),
 *   @OA\Property(property="occurrences", type="integer", example=12),
 *   @OA\Property(property="color", type="string", example="#6366F1"),
 *   @OA\Property(property="summary", type="string", example="Automatically inferred from your recent notes.")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailImportAnnotations200Response",
 *   type="object",
 *   @OA\Property(property="success", type="boolean", example=true),
 *   @OA\Property(property="data", ref="#/components/schemas/PyriBookDetailImportAnnotations200ResponseData")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailImportAnnotations200ResponseData",
 *   type="object",
 *   @OA\Property(property="import_id", type="integer", example=42, description="Unique identifier for the import job"),
 *   @OA\Property(property="status", type="string", enum={"pending"}, example="pending", description="Current status of the import job"),
 *   @OA\Property(property="message", type="string", example="Import job created successfully. Processing in background.", description="Status message for the import job")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailImportStatus200Response",
 *   type="object",
 *   @OA\Property(property="success", type="boolean", example=true),
 *   @OA\Property(property="data", ref="#/components/schemas/PyriBookDetailImportStatus200ResponseData")
 * )
 *
 * @OA\Schema(
 *   schema="PyriBookDetailImportStatus200ResponseData",
 *   type="object",
 *   @OA\Property(property="import_id", type="integer", example=42, description="Import job ID"),
 *   @OA\Property(property="status", type="string", enum={"pending","processing","completed","failed"}, example="completed", description="Current status of the import job"),
 *   @OA\Property(property="imported_count", type="integer", example=25, nullable=true, description="Number of successfully imported annotations"),
 *   @OA\Property(property="total_count", type="integer", example=30, nullable=true, description="Total number of annotations processed"),
 *   @OA\Property(property="unmatched_count", type="integer", example=3, nullable=true, description="Number of annotations that could not be matched"),
 *   @OA\Property(property="skipped_duplicates", type="integer", example=2, nullable=true, description="Number of duplicate annotations skipped"),
 *   @OA\Property(property="error_message", type="string", nullable=true, example=null, description="Error message if import failed"),
 *   @OA\Property(property="started_at", type="string", format="date-time", nullable=true, example="2025-09-03T21:42:10Z", description="When the import started processing"),
 *   @OA\Property(property="completed_at", type="string", format="date-time", nullable=true, example="2025-09-03T21:43:25Z", description="When the import completed"),
 *   @OA\Property(property="created_at", type="string", format="date-time", example="2025-09-03T21:42:05Z", description="When the import job was created")
 * )
 */

/**
 * @OA\Post(
 *     path="/pyri-book-detail---",
 *     operationId="pyriBookDetailImportAnnotations",
 *     tags={"Reading", "Import"},
 *     summary="Import Google Play Books annotations",
 *     description="Import annotations from Google Play Books markdown export files. Annotations are matched against book content using fuzzy text matching with performance protections to prevent server crashes.",
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\MediaType(
 *             mediaType="application/x-www-form-urlencoded",
 *             @OA\Schema(
 *                 type="object",
 *                 required={"action", "book_id", "file_content"},
 *                 @OA\Property(
 *                     property="action",
 *                     type="string",
 *                     enum={"import_annotations"},
 *                     description="The action to perform",
 *                     example="import_annotations"
 *                 ),
 *                 @OA\Property(
 *                     property="book_id",
 *                     type="integer",
 *                     minimum=1,
 *                     description="The ID of the book to import annotations for",
 *                     example=15
 *                 ),
 *                 @OA\Property(
 *                     property="file_content",
 *                     type="string",
 *                     description="The content of the Google Play Books markdown export file (max 10MB)",
 *                     example="# Google Play Books Export\n\n## *Chapter 1*\n\n| *This is a highlighted passage* | Added: August 22, 2025 | [1](link) |\n\n| *Another important quote* | My note about this quote | Added: August 22, 2025 | [2](link) |"
 *                 ),
 *                 @OA\Property(
 *                     property="file_name",
 *                     type="string",
 *                     description="Original filename for logging purposes",
 *                     example="milton-friedman-annotations.md"
 *                 ),
 *                 @OA\Property(
 *                     property="source_type",
 *                     type="string",
 *                     enum={"google_play_books", "kindle_notebook"},
 *                     description="The source type of the annotations",
 *                     example="google_play_books"
 *                 ),
 *                 @OA\Property(
 *                     property="replace_highlights",
 *                     type="boolean",
 *                     description="Whether to replace existing highlights (true) or keep them (false)",
 *                     example=false
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Import job created successfully",
 *         @OA\JsonContent(ref="#/components/schemas/PyriBookDetailImportAnnotations200Response")
 *     ),
 *     @OA\Response(response=400, description="Invalid request parameters", @OA\JsonContent(@OA\Property(property="error", type="string", example="book_id and file_content are required"))),
 *     @OA\Response(response=401, description="Unauthorized", @OA\JsonContent(@OA\Property(property="error", type="string", example="User authentication required"))),
 *     @OA\Response(response=403, description="Access denied", @OA\JsonContent(@OA\Property(property="error", type="string", example="Access denied or book not found"))),
 *     @OA\Response(response=413, description="File too large", @OA\JsonContent(@OA\Property(property="error", type="string", example="File too large. Maximum size is 10MB."))),
 *     @OA\Response(response=500, description="Import failed", @OA\JsonContent(@OA\Property(property="error", type="string", example="Import failed: Unable to process annotations"))),
 *     security={{"api_key": {}}}
 * )
 */
?>