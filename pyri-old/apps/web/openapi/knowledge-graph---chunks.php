<?php
/**
 * OpenAPI annotations for Knowledge Graph Chunks API
 * This file contains ONLY annotations - no actual API logic
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Post(
 *     path="/knowledge-graph---chunks",
 *     summary="Retrieve chunk text content for knowledge graph nodes",
 *     description="Fetches chunk text content from chat microservice and enriches it with book metadata including title, author, cover image, and chapter information",
 *     tags={"Knowledge Graph"},
 *     security={{"bearerAuth": {}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"chunk_ids"},
 *             @OA\Property(
 *                 property="chunk_ids",
 *                 type="array",
 *                 description="Array of chunk IDs to retrieve",
 *                 @OA\Items(type="string"),
 *                 example={"0ac1957f-2618-4b4c-a11d-723ce558d0e4", "1ac1957f-2618-4b4c-a11d-723ce558d0e3"}
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Chunks retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 @OA\Items(
 *                     @OA\Property(property="id", type="string", example="0ac1957f-2618-4b4c-a11d-723ce558d0e4"),
 *                     @OA\Property(property="book_id", type="integer", example=36),
 *                     @OA\Property(property="content", type="string", example="on the East and West Coasts. Rand had finally met Henry Hazlitt..."),
 *                     @OA\Property(property="book_title", type="string", example="Book 29 Chapter 4 Real Root Of"),
 *                     @OA\Property(property="author", type="string", example="wkhtmltopdf 0.12.6"),
 *                     @OA\Property(property="cover_image", type="string", nullable=true, example=null),
 *                     @OA\Property(property="chapter_number", type="integer", nullable=true, example=4),
 *                     @OA\Property(property="page_number", type="integer", nullable=true, example=86)
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid request - chunk_ids array is required",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="chunk_ids array is required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - invalid or missing authentication token",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Unauthorized")
 *         )
 *     ),
 *     @OA\Response(
 *         response=502,
 *         description="Bad Gateway - chat service error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Chat service error"),
 *             @OA\Property(property="error", type="string", nullable=true, example="Connection timeout")
 *         )
 *     ),
 *     @OA\Response(
 *         response=503,
 *         description="Service Unavailable - failed to connect to chat service",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Failed to connect to chat service"),
 *             @OA\Property(property="error", type="string", nullable=true, example="Connection refused")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Internal server error"),
 *             @OA\Property(property="error", type="string", nullable=true, example="Unexpected error fetching chunks")
 *         )
 *     )
 * )
 */