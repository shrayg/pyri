<?php
/**
 * OpenAPI annotations for onboarding--- API endpoint
 * This file contains ONLY OpenAPI annotations - no API logic
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/onboarding---",
 *     operationId="getOnboardingData",
 *     tags={"Onboarding"},
 *     summary="Get onboarding data",
 *     description="Retrieve default intellectual domains and user's current selections for onboarding form",
 *     security={{"bearerAuth": {}}},
 *     @OA\Response(
 *         response=200,
 *         description="Onboarding data retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(
 *                     property="default_domains",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="id", type="integer", example=1),
 *                         @OA\Property(property="domain_name", type="string", example="Philosophy"),
 *                         @OA\Property(property="domain_icon", type="string", example="bi-brain"),
 *                         @OA\Property(property="description", type="string", example="Study of fundamental questions"),
 *                         @OA\Property(property="gutenberg_topic_ids", type="string", example="[1,2,3]"),
 *                         @OA\Property(property="is_common", type="integer", example=1)
 *                     )
 *                 ),
 *                 @OA\Property(
 *                     property="user_domains",
 *                     type="array",
 *                     @OA\Items(
 *                         type="object",
 *                         @OA\Property(property="domain_name", type="string", example="Philosophy"),
 *                         @OA\Property(property="is_default", type="integer", example=1),
 *                         @OA\Property(property="is_selected", type="integer", example=1),
 *                         @OA\Property(property="default_domain_id", type="integer", example=1),
 *                         @OA\Property(property="is_custom", type="integer", example=0)
 *                     )
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - JWT token required",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Unauthorized"),
 *             @OA\Property(property="message", type="string", example="Valid JWT token required")
 *         )
 *     )
 * )
 */

/**
 * @OA\Post(
 *     path="/onboarding---",
 *     operationId="saveOnboardingData",
 *     tags={"Onboarding"},
 *     summary="Complete onboarding",
 *     description="Save user's selected intellectual domains and complete onboarding process",
 *     security={{"bearerAuth": {}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"intellectual_domains"},
 *             @OA\Property(
 *                 property="intellectual_domains",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1),
 *                     @OA\Property(property="name", type="string", example="Philosophy"),
 *                     @OA\Property(property="isCustom", type="boolean", example=false),
 *                     @OA\Property(property="gutenberg_topic_ids", type="array", @OA\Items(type="integer", example=1))
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Onboarding completed successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Onboarding completed successfully"),
 *             @OA\Property(property="selected_domains", type="array", @OA\Items(type="string", example="Philosophy")),
 *             @OA\Property(property="gutenberg_mappings", type="array", @OA\Items(type="string", example="philosophy")),
 *             @OA\Property(property="selected_domain", type="string", example="Philosophy"),
 *             @OA\Property(property="gutenberg_search", type="string", example="philosophy")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - validation error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="At least one domain must be selected")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - JWT token required",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Unauthorized"),
 *             @OA\Property(property="message", type="string", example="Valid JWT token required")
 *         )
 *     )
 * )
 */
