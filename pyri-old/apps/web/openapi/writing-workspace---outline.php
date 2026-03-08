<?php
/**
 * OpenAPI annotations for Writing Workspace Outline API
 * CRITICAL: All annotations MUST be WITHOUT /api prefix
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Schema(
 *     schema="OutlineItem",
 *     type="object",
 *     required={"id", "title", "level", "type", "sort_order"},
 *     @OA\Property(
 *         property="id",
 *         type="string",
 *         description="Unique identifier for the outline item",
 *         example="heading-1"
 *     ),
 *     @OA\Property(
 *         property="title",
 *         type="string",
 *         description="Title of the outline item",
 *         maxLength=255,
 *         example="Introduction"
 *     ),
 *     @OA\Property(
 *         property="description",
 *         type="string",
 *         nullable=true,
 *         description="Optional description of the outline item",
 *         example="Opening section with thesis statement"
 *     ),
 *     @OA\Property(
 *         property="level",
 *         type="integer",
 *         minimum=1,
 *         maximum=6,
 *         description="Heading level (1-6)",
 *         example=1
 *     ),
 *     @OA\Property(
 *         property="type",
 *         type="string",
 *         enum={"introduction", "background", "methodology", "results", "discussion", "conclusion", "content", "custom"},
 *         description="Type/category of the outline item",
 *         example="introduction"
 *     ),
 *     @OA\Property(
 *         property="sort_order",
 *         type="integer",
 *         description="Order of the item in the outline",
 *         example=0
 *     ),
 *     @OA\Property(
 *         property="is_auto_generated",
 *         type="boolean",
 *         description="Whether the item was auto-generated from document content",
 *         example=true
 *     ),
 *     @OA\Property(
 *         property="content_selector",
 *         type="string",
 *         nullable=true,
 *         description="CSS selector or position info for linked content",
 *         example="#heading-0"
 *     ),
 *     @OA\Property(
 *         property="updated_at",
 *         type="string",
 *         format="date-time",
 *         description="Last update timestamp",
 *         example="2025-08-30T10:30:00Z"
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="OutlineCollection",
 *     type="object",
 *     @OA\Property(
 *         property="outline",
 *         type="array",
 *         @OA\Items(ref="#/components/schemas/OutlineItem"),
 *         description="Array of outline items"
 *     ),
 *     @OA\Property(
 *         property="last_updated",
 *         type="string",
 *         format="date-time",
 *         description="Timestamp when outline was last retrieved",
 *         example="2025-08-30T10:30:00Z"
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="OutlineRequest",
 *     type="object",
 *     required={"project_id", "outline"},
 *     @OA\Property(
 *         property="project_id",
 *         type="integer",
 *         format="int32",
 *         minimum=1,
 *         description="ID of the project",
 *         example=1
 *     ),
 *     @OA\Property(
 *         property="outline",
 *         type="array",
 *         @OA\Items(ref="#/components/schemas/OutlineItem"),
 *         description="Array of outline items to save"
 *     ),
 *     @OA\Property(
 *         property="merge_mode",
 *         type="string",
 *         enum={"replace", "merge", "auto_generated_only"},
 *         description="How to merge with existing outline",
 *         example="replace"
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="OutlineItemUpdateRequest",
 *     type="object",
 *     required={"project_id", "item_id"},
 *     @OA\Property(
 *         property="project_id",
 *         type="integer",
 *         format="int32",
 *         minimum=1,
 *         description="ID of the project",
 *         example=1
 *     ),
 *     @OA\Property(
 *         property="item_id",
 *         type="string",
 *         description="ID of the outline item to update",
 *         example="heading-1"
 *     ),
 *     @OA\Property(
 *         property="title",
 *         type="string",
 *         maxLength=255,
 *         description="New title for the outline item",
 *         example="Updated Introduction"
 *     ),
 *     @OA\Property(
 *         property="description",
 *         type="string",
 *         nullable=true,
 *         description="New description for the outline item",
 *         example="Updated opening section"
 *     ),
 *     @OA\Property(
 *         property="level",
 *         type="integer",
 *         minimum=1,
 *         maximum=6,
 *         description="New heading level",
 *         example=2
 *     ),
 *     @OA\Property(
 *         property="type",
 *         type="string",
 *         enum={"introduction", "background", "methodology", "results", "discussion", "conclusion", "content", "custom"},
 *         description="New type for the outline item",
 *         example="content"
 *     ),
 *     @OA\Property(
 *         property="sort_order",
 *         type="integer",
 *         description="New sort order",
 *         example=1
 *     ),
 *     @OA\Property(
 *         property="content_selector",
 *         type="string",
 *         nullable=true,
 *         description="New content selector",
 *         example="#heading-1"
 *     )
 * )
 */

/**
 * @OA\Get(
 *     path="/writing-workspace---outline",
 *     summary="Get project outline",
 *     description="Retrieves the complete outline for a writing project",
 *     operationId="getProjectOutline",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="project_id",
 *         in="query",
 *         description="ID of the project to get outline for",
 *         required=true,
 *         @OA\Schema(
 *             type="integer",
 *             format="int32",
 *             minimum=1
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Outline retrieved successfully",
 *         @OA\JsonContent(ref="#/components/schemas/OutlineCollection")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing or invalid parameters",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing required fields")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied - user doesn't own the project",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Access denied")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to get outline")
 *         )
 *     )
 * )
 */

/**
 * @OA\Post(
 *     path="/writing-workspace---outline",
 *     summary="Save project outline",
 *     description="Saves a complete outline for a writing project",
 *     operationId="saveProjectOutline",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/OutlineRequest")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Outline saved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Outline saved successfully"),
 *             @OA\Property(property="items_saved", type="integer", example=5)
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing or invalid data",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing required fields")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied - user doesn't own the project",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Access denied")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to save outline")
 *         )
 *     )
 * )
 */

/**
 * @OA\Put(
 *     path="/writing-workspace---outline",
 *     summary="Update single outline item",
 *     description="Updates a single outline item in a project",
 *     operationId="updateOutlineItem",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/OutlineItemUpdateRequest")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Outline item updated successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Outline item updated successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing or invalid data",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing required fields")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied - user doesn't own the project",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Access denied")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to update outline item")
 *         )
 *     )
 * )
 */

/**
 * @OA\Delete(
 *     path="/writing-workspace---outline",
 *     summary="Delete outline item",
 *     description="Soft deletes an outline item from a project",
 *     operationId="deleteOutlineItem",
 *     tags={"Writing Workspace"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="project_id",
 *         in="query",
 *         description="ID of the project",
 *         required=true,
 *         @OA\Schema(
 *             type="integer",
 *             format="int32",
 *             minimum=1
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="item_id",
 *         in="query",
 *         description="ID of the outline item to delete",
 *         required=true,
 *         @OA\Schema(
 *             type="string"
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Outline item deleted successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Outline item deleted successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing parameters",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Missing required fields")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied - user doesn't own the project",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Access denied")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Outline item not found",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to delete outline item")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to delete outline item")
 *         )
 *     )
 * )
 */
?>