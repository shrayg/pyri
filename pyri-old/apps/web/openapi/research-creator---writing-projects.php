<?php
/**
 * @OA\Get(
 *     path="/research-creator---writing-projects",
 *     tags={"Research Creator"},
 *     summary="Get writing projects",
 *     description="Retrieves writing projects for the authenticated user with filtering and sorting options",
 *     operationId="getWritingProjects",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="action",
 *         description="Action to perform",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string", default="list", enum={"list", "get"})
 *     ),
 *     @OA\Parameter(
 *         name="status",
 *         description="Filter by project status",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string", default="all", enum={"all", "draft", "in_progress", "completed"})
 *     ),
 *     @OA\Parameter(
 *         name="sort_by",
 *         description="Field to sort by",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string", default="updated_at", enum={"title", "created_at", "updated_at", "word_count", "status"})
 *     ),
 *     @OA\Parameter(
 *         name="sort_order",
 *         description="Sort order",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string", default="DESC", enum={"ASC", "DESC"})
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         description="Number of results to return (max 100)",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="integer", default=50, minimum=1, maximum=100)
 *     ),
 *     @OA\Parameter(
 *         name="offset",
 *         description="Number of results to skip",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="integer", default=0, minimum=0)
 *     ),
 *     @OA\Parameter(
 *         name="search",
 *         description="Search term for title, description, or content",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Successfully retrieved writing projects",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="user_id", type="integer", example=18),
 *                     @OA\Property(property="title", type="string", example="My Research Paper"),
 *                     @OA\Property(property="description", type="string", example="A paper on modern literature"),
 *                     @OA\Property(property="content", type="string", example="The main content of the project..."),
 *                     @OA\Property(property="status", type="string", example="in_progress", enum={"draft", "in_progress", "completed"}),
 *                     @OA\Property(property="category_name", type="string", example="Academic Paper"),
 *                     @OA\Property(property="word_count", type="integer", example=1500),
 *                     @OA\Property(property="created_at", type="string", format="datetime", example="2024-08-28T10:30:00Z"),
 *                     @OA\Property(property="updated_at", type="string", format="datetime", example="2024-08-28T15:45:00Z")
 *                 )
 *             ),
 *             @OA\Property(
 *                 property="pagination",
 *                 type="object",
 *                 @OA\Property(property="total", type="integer", example=25),
 *                 @OA\Property(property="limit", type="integer", example=50),
 *                 @OA\Property(property="offset", type="integer", example=0),
 *                 @OA\Property(property="has_more", type="boolean", example=false)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid request parameters",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Invalid action")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - authentication required",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Authentication required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Internal server error"),
 *             @OA\Property(property="message", type="string", example="Database connection failed")
 *         )
 *     )
 * )
 */

/**
 * @OA\Delete(
 *     path="/research-creator---writing-projects",
 *     tags={"Research Creator"},
 *     summary="Delete a writing project",
 *     description="Permanently deletes a writing project and all its associated data",
 *     operationId="deleteWritingProject",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="action",
 *         description="Action to perform",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", default="delete", enum={"delete"})
 *     ),
 *     @OA\Parameter(
 *         name="project_id",
 *         description="ID of the project to delete",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="integer", example=1)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Project successfully deleted",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Project deleted successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid request - missing project ID",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Project ID required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Project not found or user doesn't have permission",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Project not found")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - authentication required",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Authentication required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="error", type="string", example="Failed to delete project")
 *         )
 *     )
 * )
 */
class ResearchCreatorWritingProjects {}
?>