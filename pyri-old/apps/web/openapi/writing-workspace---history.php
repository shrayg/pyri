<?php

use OpenApi\Annotations as OA;

/**
 * OpenAPI annotations for writing-workspace---history.php
 * Contains only annotations, no actual API logic
 */

/**
 * @OA\Get(
 *     path="/writing-workspace---history",
 *     tags={"Writing Workspace"},
 *     summary="Get version history for a project",
 *     description="List all versions for a project or get a specific version",
 *     @OA\Parameter(
 *         name="project_id",
 *         in="query",
 *         required=true,
 *         description="ID of the project to get version history for",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Parameter(
 *         name="version_id",
 *         in="query",
 *         required=false,
 *         description="ID of specific version to retrieve (if not provided, lists all versions)",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         required=false,
 *         description="Maximum number of versions to return (1-50, default 20)",
 *         @OA\Schema(type="integer", minimum=1, maximum=50, default=20)
 *     ),
 *     @OA\Parameter(
 *         name="offset",
 *         in="query",
 *         required=false,
 *         description="Number of versions to skip for pagination (default 0)",
 *         @OA\Schema(type="integer", minimum=0, default=0)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Version history retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 description="Array of version objects (when listing) or single version object (when getting specific version)",
 *                 @OA\Items(ref="#/components/schemas/WritingProjectVersion")
 *             ),
 *             @OA\Property(
 *                 property="pagination",
 *                 type="object",
 *                 description="Pagination info (only present when listing versions)",
 *                 @OA\Property(property="total", type="integer", description="Total number of versions"),
 *                 @OA\Property(property="limit", type="integer", description="Number of versions per page"),
 *                 @OA\Property(property="offset", type="integer", description="Number of versions skipped"),
 *                 @OA\Property(property="has_more", type="boolean", description="Whether there are more versions available")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing project_id",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Project ID required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Project or version not found",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Project not found")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Internal server error")
 *         )
 *     ),
 *     security={{"bearerAuth": {}}}
 * )
 */

/**
 * @OA\Post(
 *     path="/writing-workspace---history",
 *     tags={"Writing Workspace"},
 *     summary="Create a manual version",
 *     description="Create a manual version snapshot of the current project state",
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/CreateWritingProjectVersionRequest")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Version created successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="version_id", type="integer", description="ID of the created version"),
 *             @OA\Property(property="message", type="string", example="Version created successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing project_id",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Missing required parameter: project_id")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Project not found",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Project not found")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Failed to create version",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Failed to create version")
 *         )
 *     ),
 *     security={{"bearerAuth": {}}}
 * )
 */

/**
 * @OA\Put(
 *     path="/writing-workspace---history",
 *     tags={"Writing Workspace"},
 *     summary="Restore a version",
 *     description="Restore the project to a specific version state",
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/RestoreWritingProjectVersionRequest")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Version restored successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Version restored successfully"),
 *             @OA\Property(property="restored_version", type="integer", description="Version number that was restored"),
 *             @OA\Property(property="title", type="string", description="Title of the restored version"),
 *             @OA\Property(property="word_count", type="integer", description="Word count of the restored version")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing required parameters",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Missing required parameters: project_id, version_id")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Project or version not found",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Version not found"),
 *             @OA\Property(property="success", type="boolean", example=false)
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Failed to restore version"),
 *             @OA\Property(property="success", type="boolean", example=false)
 *         )
 *     ),
 *     security={{"bearerAuth": {}}}
 * )
 */

/**
 * @OA\Schema(
 *     schema="WritingProjectVersion",
 *     type="object",
 *     description="Writing project version object",
 *     @OA\Property(property="id", type="integer", description="Version ID"),
 *     @OA\Property(property="project_id", type="integer", description="Project ID"),
 *     @OA\Property(property="user_id", type="integer", description="User ID"),
 *     @OA\Property(property="version_number", type="integer", description="Sequential version number"),
 *     @OA\Property(property="title", type="string", description="Version title (project title at time of version)"),
 *     @OA\Property(property="content", type="string", description="HTML content (only included for specific version requests)"),
 *     @OA\Property(property="content_plain", type="string", description="Plain text content (only included for specific version requests)"),
 *     @OA\Property(property="word_count", type="integer", description="Word count at time of version"),
 *     @OA\Property(property="character_count", type="integer", description="Character count at time of version"),
 *     @OA\Property(
 *         property="version_type", 
 *         type="string", 
 *         enum={"auto", "manual", "milestone", "daily", "pre_operation"}, 
 *         description="Type of version"
 *     ),
 *     @OA\Property(property="trigger_reason", type="string", description="What triggered the version creation"),
 *     @OA\Property(property="version_comment", type="string", description="User or system comment about the version"),
 *     @OA\Property(
 *         property="metadata", 
 *         type="object",
 *         description="Additional metadata about the version",
 *         @OA\Property(property="original_project_word_count", type="integer"),
 *         @OA\Property(property="original_project_status", type="string"),
 *         @OA\Property(property="created_by_trigger", type="string")
 *     ),
 *     @OA\Property(property="created_at", type="string", format="date-time", description="Version creation timestamp"),
 *     @OA\Property(property="updated_at", type="string", format="date-time", description="Last update timestamp")
 * )
 */

/**
 * @OA\Schema(
 *     schema="CreateWritingProjectVersionRequest",
 *     type="object",
 *     required={"project_id"},
 *     description="Request to create a manual version",
 *     @OA\Property(property="project_id", type="integer", description="ID of the project to create version for"),
 *     @OA\Property(property="version_comment", type="string", description="Optional comment for the version", default="Manual save")
 * )
 */

/**
 * @OA\Schema(
 *     schema="RestoreWritingProjectVersionRequest",
 *     type="object",
 *     required={"project_id", "version_id"},
 *     description="Request to restore a project to a specific version",
 *     @OA\Property(property="project_id", type="integer", description="ID of the project to restore"),
 *     @OA\Property(property="version_id", type="integer", description="ID of the version to restore to"),
 *     @OA\Property(property="create_backup", type="boolean", description="Whether to create a backup before restore", default=true)
 * )
 */

?>