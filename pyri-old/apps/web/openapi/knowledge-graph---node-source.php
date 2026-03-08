<?php
/**
 * OpenAPI Annotations for Knowledge Graph Node Source API
 * CRITICAL: This file contains ONLY OpenAPI annotations, NO API logic
 */

/**
 * @OA\Post(
 *     path="/knowledge-graph---node-source",
 *     tags={"Knowledge Graph"},
 *     summary="Get detailed source information for a graph node",
 *     description="Retrieves detailed information including full text, context, and related data for a specific node in the knowledge graph",
 *     security={{"bearerAuth": {}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"node_id", "node_type"},
 *             @OA\Property(
 *                 property="node_id",
 *                 type="string",
 *                 description="Unique identifier of the node",
 *                 example="highlight_123"
 *             ),
 *             @OA\Property(
 *                 property="node_type",
 *                 type="string",
 *                 description="Type of node",
 *                 enum={"book", "source", "highlight", "ReadingSession", "note", "topic"},
 *                 example="highlight"
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Node source data retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="node_id", type="string"),
 *                 @OA\Property(property="node_type", type="string"),
 *                 @OA\Property(property="text", type="string", description="Full text content"),
 *                 @OA\Property(property="chapter", type="string", description="Chapter title"),
 *                 @OA\Property(property="page", type="integer", description="Page number"),
 *                 @OA\Property(
 *                     property="book",
 *                     type="object",
 *                     @OA\Property(property="id", type="integer"),
 *                     @OA\Property(property="title", type="string"),
 *                     @OA\Property(property="author", type="string")
 *                 ),
 *                 @OA\Property(
 *                     property="context",
 *                     type="array",
 *                     description="Surrounding highlights or related content",
 *                     @OA\Items(type="object")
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
 *         description="Bad Request - Missing required parameters"
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Not Found - Node does not exist"
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server Error - Failed to retrieve node source"
 *     )
 * )
 */

/**
 * @OA\Get(
 *     path="/knowledge-graph---node-source",
 *     tags={"Knowledge Graph"},
 *     summary="Get detailed source information for a graph node (GET method)",
 *     description="Retrieves detailed information for a node via GET request",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="node_id",
 *         in="query",
 *         required=true,
 *         description="Unique identifier of the node",
 *         @OA\Schema(type="string", example="highlight_123")
 *     ),
 *     @OA\Parameter(
 *         name="node_type",
 *         in="query",
 *         required=true,
 *         description="Type of node",
 *         @OA\Schema(
 *             type="string",
 *             enum={"book", "source", "highlight", "ReadingSession", "note", "topic"}
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Node source data retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="data", type="object")
 *         )
 *     ),
 *     @OA\Response(response=401, description="Unauthorized"),
 *     @OA\Response(response=400, description="Bad Request"),
 *     @OA\Response(response=404, description="Not Found"),
 *     @OA\Response(response=500, description="Server Error")
 * )
 */
