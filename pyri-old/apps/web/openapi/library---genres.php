<?php
/**
 * @OA\Get(
 *     path="/library---genres",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     summary="Get all genres with book counts",
 *     description="Retrieve all available genres along with the count of books in each genre",
 *     @OA\Response(
 *         response=200,
 *         description="Genres retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example=""),
 *             @OA\Property(
 *                 property="data",
 *                 type="array",
 *                 @OA\Items(
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="name", type="string", example="Fiction"),
 *                     @OA\Property(property="count", type="integer", example=15, description="Number of books in this genre")
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Authentication required",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */