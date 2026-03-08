<?php
/**
 * OpenAPI Annotations for Knowledge Graph Query API
 * CRITICAL: This file contains ONLY OpenAPI annotations, NO API logic
 */

/**
 * @OA\Get(
 *     path="/knowledge-graph---query",
 *     tags={"Knowledge Graph"},
 *     summary="Get user's knowledge graph data",
 *     description="Retrieves the user's personal knowledge graph including topics, insights, sources, and relationships from the persona service. Supports cursor-based pagination for streaming large graphs.",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform",
 *         @OA\Schema(
 *             type="string",
 *             enum={"get_user_graph", "get_topics", "get_insights", "get_sources"}
 *         )
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         required=false,
 *         description="Maximum number of nodes to return per request (for pagination)",
 *         @OA\Schema(type="integer", example=200)
 *     ),
 *     @OA\Parameter(
 *         name="cursor",
 *         in="query",
 *         required=false,
 *         description="Pagination cursor from previous response (for subsequent requests)",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="book_id",
 *         in="query",
 *         required=false,
 *         description="Filter nodes by book ID",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Parameter(
 *         name="highlight_id",
 *         in="query",
 *         required=false,
 *         description="Filter nodes by highlight ID",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Parameter(
 *         name="writing_id",
 *         in="query",
 *         required=false,
 *         description="Filter nodes by writing project ID",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Parameter(
 *         name="date_from",
 *         in="query",
 *         required=false,
 *         description="Filter nodes created from this date (ISO 8601 format: YYYY-MM-DD)",
 *         @OA\Schema(type="string", format="date", example="2025-01-01")
 *     ),
 *     @OA\Parameter(
 *         name="date_to",
 *         in="query",
 *         required=false,
 *         description="Filter nodes created until this date (ISO 8601 format: YYYY-MM-DD)",
 *         @OA\Schema(type="string", format="date", example="2025-12-31")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Graph data retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(
 *                     property="nodes",
 *                     type="array",
 *                     @OA\Items(type="object")
 *                 ),
 *                 @OA\Property(
 *                     property="relationships",
 *                     type="array",
 *                     @OA\Items(type="object")
 *                 ),
 *                 @OA\Property(
 *                     property="topics",
 *                     type="array",
 *                     @OA\Items(
 *                         @OA\Property(property="id", type="string", example="topic_concept"),
 *                         @OA\Property(property="name", type="string", example="Concept"),
 *                         @OA\Property(property="type", type="string", example="concept"),
 *                         @OA\Property(property="count", type="integer", example=42),
 *                         @OA\Property(property="subtopics", type="array", @OA\Items(type="object"))
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="insights",
 *                     type="array",
 *                     @OA\Items(
 *                         @OA\Property(property="id", type="string"),
 *                         @OA\Property(property="source", type="string"),
 *                         @OA\Property(property="timestamp", type="string", format="date-time"),
 *                         @OA\Property(property="title", type="string"),
 *                         @OA\Property(property="preview", type="string"),
 *                         @OA\Property(property="type", type="string")
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="sources",
 *                     type="array",
 *                     @OA\Items(
 *                         @OA\Property(property="id", type="string"),
 *                         @OA\Property(property="title", type="string"),
 *                         @OA\Property(property="author", type="string"),
 *                         @OA\Property(property="date", type="string", format="date-time"),
 *                         @OA\Property(property="connections", type="integer")
 *                     )
 *                 ),
 *                 @OA\Property(property="graphUrl", type="string", nullable=true),
 *                 @OA\Property(
 *                     property="pagination",
 *                     type="object",
 *                     description="Pagination metadata for streaming large graphs",
 *                     @OA\Property(property="next_cursor", type="string", nullable=true, description="Cursor for next batch of results"),
 *                     @OA\Property(property="has_more", type="boolean", description="Whether more results are available"),
 *                     @OA\Property(property="total_count", type="integer", description="Total number of nodes in current batch")
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Invalid or missing authentication token"
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad Request - Invalid action parameter"
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server Error - Failed to retrieve graph data"
 *     )
 * )
 */
