<?php

/**
 * OpenAPI annotations for settings-ai-companion endpoint
 * This file contains ONLY annotations, no actual API logic
 */

use OpenApi\Attributes as OA;

/**
 * @OA\Get(
 *     path="/settings-ai-companion---",
 *     operationId="getAICompanionSettings",
 *     tags={"Settings"},
 *     summary="Get AI companion settings",
 *     description="Returns user's AI companion settings including interaction style, proactivity level, and knowledge areas with reference data",
 *     security={{"bearerAuth":{}}},
 *     @OA\Response(
 *         response=200,
 *         description="Settings retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="settings",
 *                 type="object",
 *                 @OA\Property(property="interaction_style_id", type="integer", nullable=true),
 *                 @OA\Property(property="proactivity_level_id", type="integer", nullable=true),
 *                 @OA\Property(property="knowledge_areas_flags", type="integer")
 *             ),
 *             @OA\Property(
 *                 property="interactionStyles",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer"),
 *                     @OA\Property(property="key", type="string"),
 *                     @OA\Property(property="name", type="string"),
 *                     @OA\Property(property="description", type="string"),
 *                     @OA\Property(property="example", type="string")
 *                 )
 *             ),
 *             @OA\Property(
 *                 property="proactivityLevels",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer"),
 *                     @OA\Property(property="key", type="string"),
 *                     @OA\Property(property="name", type="string"),
 *                     @OA\Property(property="description", type="string")
 *                 )
 *             ),
 *             @OA\Property(
 *                 property="knowledgeAreas",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer"),
 *                     @OA\Property(property="key", type="string"),
 *                     @OA\Property(property="name", type="string"),
 *                     @OA\Property(property="description", type="string"),
 *                     @OA\Property(property="bitPosition", type="integer")
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Valid JWT token required",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Unauthorized"),
 *             @OA\Property(property="message", type="string", example="Valid JWT token required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string")
 *         )
 *     )
 * )
 */
class GetAICompanionSettingsEndpoint {}

/**
 * @OA\Post(
 *     path="/settings-ai-companion---",
 *     operationId="saveAICompanionSettings",
 *     tags={"Settings"},
 *     summary="Save AI companion settings",
 *     description="Updates user's AI companion settings including interaction style, proactivity level, and knowledge areas",
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="interaction_style_id", type="integer", nullable=true, example=1),
 *             @OA\Property(property="proactivity_level_id", type="integer", nullable=true, example=2),
 *             @OA\Property(property="knowledge_areas_flags", type="integer", example=0)
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Settings saved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="AI companion settings saved successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Invalid input",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Valid JWT token required",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string", example="Unauthorized"),
 *             @OA\Property(property="message", type="string", example="Valid JWT token required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string")
 *         )
 *     )
 * )
 */
class SaveAICompanionSettingsEndpoint {}

?>
