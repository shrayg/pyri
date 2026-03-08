<?php

/**
 * @OA\Get(
 *     path="/reading-interface---",
 *     tags={"Reading"},
 *     security={{"bearerAuth":{}}},
 *     summary="Reading Interface Operations",
 *     description="Handles various reading interface operations including book info, content, TOC, progress, and notes",
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         description="Action to perform",
 *         required=true,
 *         @OA\Schema(
 *             type="string",
 *             enum={"get_book_info", "get_table_of_contents", "get_chapter_content", "get_reading_analytics", "get_chapter_progress", "get_anchor_map", "get_notes", "search_content", "list_objectives", "get_summary_history", "calculate_scores"}
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="book_id",
 *         in="query",
 *         description="Book ID",
 *         required=true,
 *         @OA\Schema(type="integer", minimum=1)
 *     ),
 *     @OA\Parameter(
 *         name="chapter",
 *         in="query",
 *         description="Chapter number (required for get_chapter_content)",
 *         required=false,
 *         @OA\Schema(type="integer", minimum=1)
 *     ),
 *     @OA\Parameter(
 *         name="q",
 *         in="query",
 *         description="Search query (required for search_content)",
 *         required=false,
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="search_type",
 *         in="query",
 *         description="Search type (for search_content)",
 *         required=false,
 *         @OA\Schema(type="string", enum={"content", "notes", "mixed"}, default="mixed")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Operation successful",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="data", type="object", description="Response data varies by action")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Resource not found",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 *
 * @OA\Post(
 *     path="/reading-interface---",
 *     tags={"Reading"},
 *     security={{"bearerAuth":{}}},
 *     summary="Reading Interface Updates",
 *     description="Handle reading interface updates like progress tracking and note operations",
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         description="Action to perform",
 *         required=true,
 *         @OA\Schema(
 *             type="string",
 *             enum={"save_note", "update_note", "delete_highlight", "update_progress", "update_reading_position", "save_theme_settings", "generate_objective", "approve_objective", "update_objective", "delete_objective", "complete_session"}
 *         )
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         description="Request data varies by action type",
 *         @OA\JsonContent(
 *             oneOf={
 *                 @OA\Schema(
 *                     description="For save_note operation",
 *                     @OA\Property(property="book_id", type="integer", minimum=1),
 *                     @OA\Property(property="chapter_number", type="integer", minimum=1),
 *                     @OA\Property(property="character_start", type="integer"),
 *                     @OA\Property(property="character_end", type="integer"),
 *                     @OA\Property(property="selected_text", type="string"),
 *                     @OA\Property(property="note_text", type="string"),
 *                     @OA\Property(property="content", type="string", description="Note content"),
 *                     @OA\Property(property="highlight_color", type="string")
 *                 ),
 *                 @OA\Schema(
 *                     description="For update_note operation",
 *                     @OA\Property(property="note_id", type="integer", minimum=1, description="ID of the note to update"),
 *                     @OA\Property(property="content", type="string", description="Note content"),
 *                     @OA\Property(property="highlight_color", type="string", description="Highlight color"),
 *                     @OA\Property(property="highlight_id", type="integer", description="ID of the associated highlight")
 *                 ),
 *                 @OA\Schema(
 *                     description="For delete_highlight operation",
 *                     @OA\Property(property="highlight_id", type="integer", minimum=1, description="ID of the highlight to delete")
 *                 ),
 *                 @OA\Schema(
 *                     description="For update_reading_position action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1),
 *                     @OA\Property(property="chapter_number", type="integer", minimum=1),
 *                     @OA\Property(property="words_read", type="integer"),
 *                     @OA\Property(property="scroll_position", type="number"),
 *                     @OA\Property(property="reading_time_seconds", type="integer"),
 *                     @OA\Property(
 *                         property="chapter_progress", 
 *                         type="array", 
 *                         @OA\Items(
 *                             @OA\Property(property="chapter_number", type="integer"),
 *                             @OA\Property(property="words_read", type="integer"),
 *                             @OA\Property(property="progress_percentage", type="number"),
 *                             @OA\Property(property="reading_time_minutes", type="integer")
 *                         )
 *                     )
 *                 ),
 *                 @OA\Schema(
 *                     description="For update_progress action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1),
 *                     @OA\Property(property="current_page", type="integer"),
 *                     @OA\Property(property="progress_percentage", type="number"),
 *                     @OA\Property(property="current_chapter_id", type="integer"),
 *                     @OA\Property(property="current_chapter_title", type="string"),
 *                     @OA\Property(property="comprehension_score", type="number", nullable=true),
 *                     @OA\Property(property="engagement_score", type="number", nullable=true),
 *                     @OA\Property(property="reading_speed_wpm", type="integer", nullable=true),
 *                     @OA\Property(property="session_time_minutes", type="integer"),
 *                     @OA\Property(
 *                         property="reading_position",
 *                         type="object",
 *                         nullable=true,
 *                         description="Optional reading position data",
 *                         @OA\Property(property="chapter", type="integer"),
 *                         @OA\Property(property="scrollY", type="number"),
 *                         @OA\Property(property="relativePosition", type="number", minimum=0, maximum=1),
 *                         @OA\Property(property="loadedChapters", type="array", @OA\Items(type="integer")),
 *                         @OA\Property(property="viewportHeight", type="integer"),
 *                         @OA\Property(property="chapterHeight", type="integer")
 *                     )
 *                 ),
 *                 @OA\Schema(
 *                     description="For generate_objective action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1),
 *                     @OA\Property(property="message", type="string", description="Optional message for objective adjustment")
 *                 ),
 *                 @OA\Schema(
 *                     description="For approve_objective action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1)
 *                 ),
 *                 @OA\Schema(
 *                     description="For update_objective action",
 *                     @OA\Property(property="objective_id", type="integer", minimum=1, description="ID of the objective to update"),
 *                     @OA\Property(property="objective", type="string", description="Updated objective text")
 *                 ),
 *                 @OA\Schema(
 *                     description="For delete_objective action",
 *                     @OA\Property(property="objective_id", type="integer", minimum=1, description="ID of the objective to delete")
 *                 ),
 *                 @OA\Schema(
 *                     description="For complete_session action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1)
 *                 ),
 *                 @OA\Schema(
 *                     description="For save_theme_settings action",
 *                     @OA\Property(property="book_id", type="integer", minimum=1),
 *                     @OA\Property(property="theme", type="string"),
 *                     @OA\Property(property="fontSize", type="integer"),
 *                     @OA\Property(property="lineSpacing", type="number"),
 *                     @OA\Property(property="lineWidth", type="string"),
 *                     @OA\Property(property="fontFamily", type="string")
 *                 )
 *             }
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Operation successful",
 *         @OA\JsonContent(ref="#/components/schemas/Success")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */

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

/**
 * @OA\Schema(
 *     schema="ReadingObjective",
 *     description="Reading objective for a user's book",
 *     @OA\Property(property="id", type="integer", description="Objective ID"),
 *     @OA\Property(property="objective", type="string", description="Objective text"),
 *     @OA\Property(property="is_completed", type="boolean", description="Whether objective is completed"),
 *     @OA\Property(property="created_at", type="string", format="date-time", description="Creation timestamp"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", description="Last update timestamp")
 * )
 */

/**
 * @OA\Schema(
 *     schema="ReadingSummary",
 *     description="Reading session summary",
 *     @OA\Property(property="date", type="string", format="date-time", description="Session date"),
 *     @OA\Property(property="summary", type="string", description="Session summary text"),
 *     @OA\Property(
 *         property="chapters",
 *         type="array",
 *         description="Chapters read in this session",
 *         @OA\Items(type="integer")
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="ObjectivesListResponse",
 *     description="Response for list_objectives action",
 *     @OA\Property(
 *         property="objectives",
 *         type="array",
 *         description="List of reading objectives",
 *         @OA\Items(ref="#/components/schemas/ReadingObjective")
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="EngagementMetrics",
 *     description="Engagement metrics breakdown",
 *     @OA\Property(property="highlights", type="integer", description="Total highlight count"),
 *     @OA\Property(property="highlights_per_1k", type="number", description="Highlights per 1000 words"),
 *     @OA\Property(property="notes", type="integer", description="Total notes count"),
 *     @OA\Property(property="notes_per_1k", type="number", description="Notes per 1000 words"),
 *     @OA\Property(property="chat_messages", type="integer", description="Total chat messages about this book"),
 *     @OA\Property(property="chat_per_chapter", type="number", description="Chat messages per chapter"),
 *     @OA\Property(property="reading_time_minutes", type="integer", description="Total reading time in minutes"),
 *     @OA\Property(property="expected_time_minutes", type="number", description="Expected reading time based on word count and speed"),
 *     @OA\Property(property="time_ratio", type="number", description="Ratio of actual to expected reading time"),
 *     @OA\Property(property="sessions", type="integer", description="Number of reading sessions"),
 *     @OA\Property(property="total_words", type="integer", description="Total word count of the book"),
 *     @OA\Property(property="chapters", type="integer", description="Number of chapters in the book")
 * )
 */

/**
 * @OA\Schema(
 *     schema="ComprehensionMetrics",
 *     description="Comprehension metrics from Bloom's Taxonomy",
 *     @OA\Property(
 *         property="bloom_distribution",
 *         type="object",
 *         description="Distribution of concepts across Bloom's Taxonomy levels (1=Remember to 6=Create)",
 *         @OA\AdditionalProperties(type="integer")
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="CalculateScoresResponse",
 *     description="Response for calculate_scores action with comprehension and engagement scores",
 *     @OA\Property(property="comprehension_score", type="number", example=45.5, description="Comprehension score (0-100) based on Bloom's Taxonomy distribution"),
 *     @OA\Property(property="engagement_score", type="number", example=67.8, description="Engagement score (0-100) based on highlights, notes, chat, reading time"),
 *     @OA\Property(
 *         property="metrics",
 *         type="object",
 *         description="Detailed metrics breakdown",
 *         @OA\Property(property="engagement", ref="#/components/schemas/EngagementMetrics"),
 *         @OA\Property(property="comprehension", ref="#/components/schemas/ComprehensionMetrics")
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="GenerateObjectiveResponse",
 *     description="Response for generate_objective action",
 *     @OA\Property(property="objective", type="string", description="Generated objective text"),
 *     @OA\Property(property="objectiveId", type="integer", nullable=true, description="ID of generated objective")
 * )
 */

/**
 * @OA\Schema(
 *     schema="CompleteSessionResponse",
 *     description="Response for complete_session action",
 *     @OA\Property(property="summary", type="string", description="Reading session summary")
 * )
 */

/**
 * @OA\Schema(
 *     schema="SummaryHistoryResponse",
 *     description="Response for get_summary_history action",
 *     @OA\Property(
 *         property="summaries",
 *         type="array",
 *         description="List of reading session summaries",
 *         @OA\Items(ref="#/components/schemas/ReadingSummary")
 *     )
 * )
 */

?>