<?php
/**
 * OpenAPI annotations for Writing Workspace Project Loading API
 * CRITICAL: All annotations MUST be WITHOUT /api prefix
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/writing-workspace---project",
 *     summary="Load writing project for workspace",
 *     description="Loads a complete writing project with all sections, annotations, and metadata for the writing workspace",
 *     operationId="getWritingWorkspaceProject",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="project_id",
 *         in="query",
 *         description="ID of the project to load",
 *         required=true,
 *         @OA\Schema(
 *             type="integer",
 *             format="int32",
 *             minimum=1
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Project loaded successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="id", type="integer", description="Project ID"),
 *                 @OA\Property(property="title", type="string", description="Project title"),
 *                 @OA\Property(property="description", type="string", description="Project description"),
 *                 @OA\Property(property="category", type="string", enum={"article", "essay", "research", "creative", "analysis", "report", "other"}),
 *                 @OA\Property(property="status", type="string", enum={"draft", "active", "completed", "archived"}),
 *                 @OA\Property(property="word_count", type="integer", description="Current word count"),
 *                 @OA\Property(property="content", type="string", description="HTML content"),
 *                 @OA\Property(property="content_plain", type="string", description="Plain text content"),
 *                 @OA\Property(
 *                     property="content_stats",
 *                     type="object",
 *                     @OA\Property(property="word_count", type="integer"),
 *                     @OA\Property(property="character_count", type="integer"),
 *                     @OA\Property(property="paragraph_count", type="integer"),
 *                     @OA\Property(
 *                         property="reading_time",
 *                         type="object",
 *                         @OA\Property(property="total_minutes", type="integer"),
 *                         @OA\Property(property="display", type="string")
 *                     ),
 *                     @OA\Property(
 *                         property="complexity",
 *                         type="object",
 *                         @OA\Property(property="readability_score", type="number"),
 *                         @OA\Property(property="readability_level", type="string")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="sections",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="id", type="integer"),
 *                         @OA\Property(property="title", type="string"),
 *                         @OA\Property(property="type", type="string"),
 *                         @OA\Property(property="order", type="integer"),
 *                         @OA\Property(property="word_count", type="integer"),
 *                         @OA\Property(property="content_preview", type="string")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="annotations",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="id", type="integer"),
 *                         @OA\Property(property="type", type="string"),
 *                         @OA\Property(property="text", type="string"),
 *                         @OA\Property(property="position_start", type="integer"),
 *                         @OA\Property(property="position_end", type="integer")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="editor_config",
 *                     type="object",
 *                     @OA\Property(property="auto_save_interval", type="integer"),
 *                     @OA\Property(property="spell_check", type="boolean"),
 *                     @OA\Property(property="citation_format", type="string")
 *                 ),
 *                 @OA\Property(property="created_at", type="string", format="date-time"),
 *                 @OA\Property(property="updated_at", type="string", format="date-time"),
 *                 @OA\Property(property="last_modified", type="string", format="date-time")
 *             ),
 *             @OA\Property(
 *                 property="meta",
 *                 type="object",
 *                 @OA\Property(property="loaded_at", type="string", format="date-time"),
 *                 @OA\Property(property="sections_count", type="integer"),
 *                 @OA\Property(property="annotations_count", type="integer")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing or invalid project_id",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Project ID required")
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
 *             @OA\Property(property="error", type="string", example="Failed to load project"),
 *             @OA\Property(property="message", type="string", example="An internal error occurred")
 *         )
 *     )
 * )
 */
?>