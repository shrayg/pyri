<?php

use OpenApi\Annotations as OA;

/**
 * User Profile API Endpoint
 * 
 * @OA\Get(
 *     path="/_user-profile",
 *     summary="Get User Profile",
 *     description="Retrieve the current user's profile information including personal details, preferences, and statistics",
 *     operationId="getUserProfile",
 *     tags={"User"},
 *     security={{"bearerAuth":{}}},

 *     @OA\Response(
 *         response=200,
 *         description="User profile retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="name", type="string", example="John Doe"),
 *             @OA\Property(property="email", type="string", format="email", example="john.doe@example.com"),
 *             @OA\Property(property="profileCompletion", type="integer", example=97),
 *             @OA\Property(property="avatar", type="string", nullable=true, example=null),
 *             @OA\Property(property="joinDate", type="string", format="date-time", example="2025-08-03 20:29:24"),
 *             @OA\Property(
 *                 property="preferences",
 *                 type="object",
 *                 @OA\Property(property="theme", type="string", example="light"),
 *                 @OA\Property(property="notifications", type="boolean", example=true),
 *                 @OA\Property(property="newsletter", type="boolean", example=false)
 *             ),
 *             @OA\Property(
 *                 property="profileCompletionSteps",
 *                 type="object",
 *                 @OA\Property(property="total", type="integer", example=3),
 *                 @OA\Property(property="current", type="integer", example=3)
 *             ),
 *             @OA\Property(property="readingPaceLevel", type="integer", example=3)
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="User not found",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method not allowed",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 * 
 * @OA\Put(
 *     path="/_user-profile",
 *     summary="Update User Profile",
 *     description="Update the current user's profile information",
 *     operationId="updateUserProfile",
 *     tags={"User"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             @OA\Property(property="name", type="string"),
 *             @OA\Property(property="email", type="string", format="email"),
 *             @OA\Property(
 *                 property="preferences",
 *                 type="object",
 *                 @OA\Property(property="theme", type="string", enum={"light", "dark"}),
 *                 @OA\Property(property="notifications", type="boolean"),
 *                 @OA\Property(property="newsletter", type="boolean")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Profile updated successfully",
 *         @OA\JsonContent(ref="#/components/schemas/Success")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid input",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="User not found",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */
class UserProfile{
    // This class is intentionally left empty as the annotations above define the API endpoint.
}