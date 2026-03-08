<?php
/**
 * OpenAPI annotations for Writing Workspace Auto-Save API
 * CRITICAL: All annotations MUST be WITHOUT /api prefix
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Post(
 *     path="/writing-workspace---autosave",
 *     summary="Auto-save writing project content",
 *     description="Performs background auto-save of project content with conflict detection and rate limiting",
 *     operationId="autoSaveWritingWorkspaceProject",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         description="Auto-save request data. For new projects, omit project_id to create a new project.",
 *         @OA\JsonContent(
 *             type="object",
 *             required={"content"},
 *             @OA\Property(
 *                 property="project_id",
 *                 type="integer",
 *                 format="int32",
 *                 description="ID of the project to auto-save. Omit to create a new project.",
 *                 example=1,
 *                 nullable=true
 *             ),
 *             @OA\Property(
 *                 property="content",
 *                 type="string",
 *                 description="HTML content to save",
 *                 example="<h1>Introduction</h1><p>This is the content...</p>"
 *             ),
 *             @OA\Property(
 *                 property="title",
 *                 type="string",
 *                 description="Project title (required for new projects, optional for existing)",
 *                 example="My New Document",
 *                 nullable=true
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Auto-save completed successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="project_id", type="integer", description="Project ID (included when new project is created)", example=123, nullable=true),
 *             @OA\Property(property="saved_at", type="string", format="date-time", example="2025-08-15T08:08:33+02:00"),
 *             @OA\Property(
 *                 property="content_stats",
 *                 type="object",
 *                 @OA\Property(property="word_count", type="integer", example=150),
 *                 @OA\Property(property="character_count", type="integer", example=890),
 *                 @OA\Property(property="paragraph_count", type="integer", example=3),
 *                 @OA\Property(
 *                     property="reading_time",
 *                     type="object",
 *                     @OA\Property(property="total_minutes", type="integer", example=1),
 *                     @OA\Property(property="display", type="string", example="1m")
 *                 ),
 *                 @OA\Property(property="last_updated", type="string", format="date-time")
 *             ),
 *             @OA\Property(property="conflicts", type="boolean", example=false),
 *             @OA\Property(
 *                 property="meta",
 *                 type="object",
 *                 @OA\Property(property="word_count", type="integer"),
 *                 @OA\Property(property="character_count", type="integer"),
 *                 @OA\Property(property="auto_save", type="boolean", example=true),
 *                 @OA\Property(property="new_project", type="boolean", description="True if this was a new project creation", example=false)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Auto-save conflict detected",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="conflict", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Content has been modified by another session"),
 *             @OA\Property(property="timestamp", type="string", format="date-time")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - invalid input data",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="project_id and content are required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - user not authenticated",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Unauthorized")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Project not found or user doesn't have access",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Project not found")
 *         )
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method not allowed",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Method not allowed")
 *         )
 *     ),
 *     @OA\Response(
 *         response=429,
 *         description="Rate limit exceeded - too many auto-save requests",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Rate limit exceeded")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Auto-save failed"),
 *             @OA\Property(property="message", type="string", example="An internal error occurred")
 *         )
 *     )
 * )
 */
?>