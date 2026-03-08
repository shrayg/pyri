<?php
/**
 * @OA\Get(
 *     path="/user-onboarding-status",
 *     summary="Get user onboarding status",
 *     description="Determines if the authenticated user is new (needs onboarding) or returning (goes to app)",
 *     tags={"Authentication", "User"},
 *     security={{"bearerAuth": {}}},
 *     @OA\Response(
 *         response=200,
 *         description="User onboarding status retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="user_id", type="integer", example=27),
 *                 @OA\Property(property="is_new_user", type="boolean", example=true),
 *                 @OA\Property(property="redirect_to", type="string", enum={"onboarding", "home-new-user", "home-app-user"}, example="home-new-user"),
 *                 @OA\Property(
 *                     property="user_status",
 *                     type="object",
 *                     @OA\Property(property="email", type="string", example="test@pyri-cognito.test"),
 *                     @OA\Property(property="profile_completion", type="integer", example=25),
 *                     @OA\Property(property="has_activity", type="boolean", example=false),
 *                     @OA\Property(property="has_completed_onboarding", type="boolean", example=false),
 *                     @OA\Property(property="is_cognito_user", type="boolean", example=true),
 *                     @OA\Property(property="account_age_minutes", type="number", example=2.5),
 *                     @OA\Property(property="last_login", type="string", nullable=true, example="2025-08-19 12:30:00")
 *                 ),
 *                 @OA\Property(
 *                     property="decision_factors",
 *                     type="object",
 *                     @OA\Property(property="recently_created", type="boolean", example=true),
 *                     @OA\Property(property="low_profile_completion", type="boolean", example=true),
 *                     @OA\Property(property="was_migrated", type="boolean", example=false),
 *                     @OA\Property(property="has_activity", type="boolean", example=false),
 *                     @OA\Property(property="has_completed_onboarding", type="boolean", example=false)
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="User not authenticated",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Authentication required"),
 *             @OA\Property(property="message", type="string", example="Please sign in to access this resource")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Internal server error"),
 *             @OA\Property(property="message", type="string", example="Could not determine user onboarding status")
 *         )
 *     )
 * )
 */
?>