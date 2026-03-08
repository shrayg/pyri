<?php
/**
 * OpenAPI annotations for Knowledge Graph Highlights API
 * This file contains ONLY annotations - no actual API logic
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Post(
 *     path="/knowledge-graph---highlights",
 *     summary="Retrieve highlight details for knowledge graph nodes",
 *     description="Fetches highlight details including selected text, notes, and book metadata for specified highlight IDs",
 *     tags={"Knowledge Graph"},
 *     security={{"bearerAuth": {}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"highlight_ids"},
 *             @OA\Property(
 *                 property="highlight_ids",
 *                 type="array",
 *                 description="Array of highlight IDs to retrieve",
 *                 @OA\Items(type="integer"),
 *                 example={82275, 82276}
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Highlights retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 @OA\Items(
 *                     @OA\Property(property="id", type="integer", example=82275),
 *                     @OA\Property(property="book_id", type="integer", example=29),
 *                     @OA\Property(property="selected_text", type="string", example="she saw herself as a genius who transcended time"),
 *                     @OA\Property(property="highlight_color", type="string", example="yellow"),
 *                     @OA\Property(property="chapter_number", type="integer", example=5),
 *                     @OA\Property(property="page_number", type="integer", nullable=true, example=null),
 *                     @OA\Property(property="created_at", type="string", format="date-time", example="2024-01-15T10:30:00Z"),
 *                     @OA\Property(property="book_title", type="string", example="Book 29 Chapter 4 Real Root Of"),
 *                     @OA\Property(property="author", type="string", example="wkhtmltopdf 0.12.6"),
 *                     @OA\Property(property="cover_image", type="string", nullable=true, example=null),
 *                     @OA\Property(property="note_text", type="string", nullable=true, example="This is an interesting insight"),
 *                     @OA\Property(property="note_id", type="integer", nullable=true, example=12345),
 *                     @OA\Property(property="note_created_at", type="string", format="date-time", nullable=true, example="2024-01-15T11:00:00Z")
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid request - highlight_ids array is required",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="highlight_ids array is required")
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
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Internal server error"),
 *             @OA\Property(property="error", type="string", nullable=true, example="Database connection failed")
 *         )
 *     )
 * )
 */