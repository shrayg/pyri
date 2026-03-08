<?php
/**
 * @OA\Get(
 *     path="/library---gutenberg-topics",
 *     tags={"Library"},
 *     summary="Get Gutenberg Topics",
 *     description="Retrieves all active Gutenberg topics organized by category for Select2 dropdown",
 *     operationId="getGutenbergTopics",
 *     security={{"bearerAuth": {}}},
 *     @OA\Response(
 *         response=200,
 *         description="Successfully retrieved Gutenberg topics",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example=""),
 *             @OA\Property(
 *                 property="topics",
 *                 type="array",
 *                 description="Topics organized by category for Select2",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="text", type="string", description="Category name", example="Philosophy"),
 *                     @OA\Property(
 *                         property="children",
 *                         type="array",
 *                         @OA\Items(
 *                             type="object",
 *                             @OA\Property(property="id", type="string", description="Topic key", example="philosophy"),
 *                             @OA\Property(property="text", type="string", description="Topic name", example="Philosophy"),
 *                             @OA\Property(property="title", type="string", description="Topic description", example="Philosophy, ethics, logic, and metaphysics")
 *                         )
 *                     )
 *                 )
 *             ),
 *             @OA\Property(property="total_count", type="integer", description="Total number of topics", example=69)
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - invalid or missing authentication token"
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method not allowed - only GET requests are accepted"
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error"
 *     )
 * )
 */