<?php

use OpenApi\Attributes as OA;

/**
 * @OA\Get(
 *     path="/home-app-user---writing-progress",
 *     summary="Get Writing Progress for Home Dashboard",
 *     description="Retrieves writing projects and progress for the authenticated user's home dashboard",
 *     operationId="getWritingProgress",
 *     tags={"Home Dashboard"},
 *     security={{"bearerAuth": {}}},
 *     @OA\Response(
 *         response=200,
 *         description="Writing progress data retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="writings",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="title", type="string", example="My Research Paper"),
 *                     @OA\Property(property="type", type="string", example="research"),
 *                     @OA\Property(property="word_count", type="integer", example=1250),
 *                     @OA\Property(property="target_words", type="integer", example=5000),
 *                     @OA\Property(property="progress_percentage", type="number", example=25.0),
 *                     @OA\Property(property="last_updated", type="string", format="date-time")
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