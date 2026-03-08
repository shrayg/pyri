<?php

use OpenApi\Attributes as OA;

/**
 * @OA\Get(
 *     path="/home-app-user---reading-progress",
 *     summary="Get Reading Progress for Home Dashboard",
 *     description="Retrieves books with reading progress for the authenticated user's home dashboard",
 *     operationId="getReadingProgress",
 *     tags={"Home Dashboard"},
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         description="Maximum number of books to return (1-10, default: 5)",
 *         required=false,
 *         @OA\Schema(type="integer", minimum=1, maximum=10, default=5)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Reading progress data retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="title", type="string", example="The Great Gatsby"),
 *                     @OA\Property(property="author", type="string", example="F. Scott Fitzgerald"),
 *                     @OA\Property(property="cover_image", type="string", nullable=true),
 *                     @OA\Property(property="progress_percentage", type="string", example="45.2"),
 *                     @OA\Property(property="last_read_at", type="string", format="date-time")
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