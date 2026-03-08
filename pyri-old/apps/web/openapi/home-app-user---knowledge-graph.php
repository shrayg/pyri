<?php

use OpenApi\Attributes as OA;

/**
 * @OA\Get(
 *     path="/home-app-user---knowledge-graph",
 *     summary="Get Knowledge Graph Data for Home Dashboard",
 *     description="Retrieves knowledge graph data for books read by the authenticated user",
 *     operationId="getKnowledgeGraphData",
 *     tags={"Home Dashboard"},
 *     security={{"bearerAuth": {}}},
 *     @OA\Response(
 *         response=200,
 *         description="Knowledge graph data retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="books",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="title", type="string", example="The Great Gatsby"),
 *                     @OA\Property(property="author", type="string", example="F. Scott Fitzgerald"),
 *                     @OA\Property(property="graphImage", type="string", nullable=true),
 *                     @OA\Property(property="progress", type="number", example=45.2),
 *                     @OA\Property(property="connections", type="integer", example=12)
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - invalid or missing authentication token"
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error"
 *     )
 * )
 */