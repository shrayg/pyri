<?php
/**
 * OpenAPI annotations for Writing Workspace Content Update API
 * CRITICAL: All annotations MUST be WITHOUT /api prefix
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Put(
 *     path="/writing-workspace---content",
 *     summary="Update writing project content",
 *     description="Performs full content update with version control, outline generation, and citation extraction",
 *     operationId="updateWritingWorkspaceContent",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         description="Content update request data",
 *         @OA\JsonContent(
 *             type="object",
 *             required={"project_id", "content"},
 *             @OA\Property(
 *                 property="project_id",
 *                 type="integer",
 *                 format="int32",
 *                 description="ID of the project to update",
 *                 example=1
 *             ),
 *             @OA\Property(
 *                 property="content",
 *                 type="string",
 *                 description="Complete HTML content to update",
 *                 example="<h1>Introduction</h1><p>Updated content with new structure...</p><h2>Background</h2><p>Additional content...</p>"
 *             ),
 *             @OA\Property(
 *                 property="version_comment",
 *                 type="string",
 *                 description="Optional comment describing this version",
 *                 example="Added structured content with headings"
 *             ),
 *             @OA\Property(
 *                 property="force_update",
 *                 type="boolean",
 *                 description="Force update even if conflicts are detected",
 *                 example=false
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Content updated successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="updated_at", type="string", format="date-time", example="2025-08-15T08:09:52+02:00"),
 *             @OA\Property(
 *                 property="content_stats",
 *                 type="object",
 *                 @OA\Property(property="word_count", type="integer", example=250),
 *                 @OA\Property(property="character_count", type="integer", example=1456),
 *                 @OA\Property(property="paragraph_count", type="integer", example=4),
 *                 @OA\Property(property="heading_count", type="integer", example=2),
 *                 @OA\Property(property="citation_count", type="integer", example=0),
 *                 @OA\Property(
 *                     property="reading_time",
 *                     type="object",
 *                     @OA\Property(property="total_minutes", type="integer", example=2),
 *                     @OA\Property(property="display", type="string", example="2m")
 *                 ),
 *                 @OA\Property(
 *                     property="complexity",
 *                     type="object",
 *                     @OA\Property(property="readability_score", type="number", example=65.4),
 *                     @OA\Property(property="readability_level", type="string", example="Standard")
 *                 ),
 *                 @OA\Property(
 *                     property="top_keywords",
 *                     type="object",
 *                     description="Top 5 keywords with frequency count"
 *                 ),
 *                 @OA\Property(property="last_updated", type="string", format="date-time")
 *             ),
 *             @OA\Property(
 *                 property="outline",
 *                 type="array",
 *                 description="Generated document outline",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="level", type="integer", description="Heading level (1-6)"),
 *                     @OA\Property(property="title", type="string", description="Heading text"),
 *                     @OA\Property(property="id", type="string", description="URL-safe ID"),
 *                     @OA\Property(property="type", type="string", description="Section type classification")
 *                 )
 *             ),
 *             @OA\Property(
 *                 property="citations",
 *                 type="array",
 *                 description="Extracted citations from content",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="full_match", type="string"),
 *                     @OA\Property(property="author", type="string"),
 *                     @OA\Property(property="year", type="string"),
 *                     @OA\Property(property="page", type="string")
 *                 )
 *             ),
 *             @OA\Property(property="backup_created", type="boolean", description="Whether version backup was created"),
 *             @OA\Property(
 *                 property="meta",
 *                 type="object",
 *                 @OA\Property(property="word_count", type="integer"),
 *                 @OA\Property(property="character_count", type="integer"),
 *                 @OA\Property(property="sections_updated", type="integer"),
 *                 @OA\Property(property="citations_found", type="integer"),
 *                 @OA\Property(property="version_backup", type="boolean")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Content update conflict detected",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="conflict", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Content has been modified. Use force_update to override."),
 *             @OA\Property(property="current_content", type="string", description="Current content in database"),
 *             @OA\Property(property="current_modified", type="string", format="date-time", description="Current modification timestamp")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - invalid input data",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing required parameter: content")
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
 *         description="Rate limit exceeded",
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
 *             @OA\Property(property="error", type="string", example="Content update failed"),
 *             @OA\Property(property="message", type="string", example="An internal error occurred")
 *         )
 *     )
 * )
 */

/**
 * @OA\Delete(
 *     path="/writing-workspace---content",
 *     summary="Delete writing project",
 *     description="Permanently delete a writing project with all its associated data. Creates a backup before deletion.",
 *     operationId="deleteWritingWorkspaceProject",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="project_id",
 *         in="query",
 *         required=true,
 *         description="ID of the project to delete",
 *         @OA\Schema(type="integer", format="int32", example=1)
 *     ),
 *     @OA\RequestBody(
 *         required=false,
 *         description="Optional delete request data (can also use query parameter)",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(
 *                 property="project_id",
 *                 type="integer",
 *                 format="int32",
 *                 description="ID of the project to delete",
 *                 example=1
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Project deleted successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Project deleted successfully"),
 *             @OA\Property(property="project_id", type="integer", example=1),
 *             @OA\Property(property="project_title", type="string", example="My Research Paper"),
 *             @OA\Property(property="deleted_at", type="string", format="date-time", example="2025-08-28T10:15:30+00:00")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing or invalid project ID",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing project_id parameter")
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
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Project not found"),
 *             @OA\Property(property="message", type="string", example="Project not found")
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
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Project deletion failed"),
 *             @OA\Property(property="message", type="string", example="An internal error occurred")
 *         )
 *     )
 * )
 */
?>