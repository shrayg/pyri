<?php
/**
 * OpenAPI annotations for Cognito configuration endpoint
 */

/**
 * @OA\Get(
 *     path="/cognito-config",
 *     tags={"Authentication"},
 *     summary="Get Cognito authentication configuration",
 *     description="Returns environment-specific Cognito configuration for frontend authentication setup",
 *     operationId="getCognitoConfig",
 *     @OA\Response(
 *         response=200,
 *         description="Configuration retrieved successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="authority", type="string", example="https://cognito-idp.eu-north-1.amazonaws.com/eu-north-1_av8nmlbuI"),
 *                 @OA\Property(property="client_id", type="string", example="4cn16qdh7ov5hcu98mhfpricqe"),
 *                 @OA\Property(property="redirect_uri", type="string", example="http://localhost/auth-callback"),
 *                 @OA\Property(property="post_logout_redirect_uri", type="string", example="http://localhost/"),
 *                 @OA\Property(property="silent_redirect_uri", type="string", example="http://localhost/silent-refresh.html"),
 *                 @OA\Property(property="response_type", type="string", example="code"),
 *                 @OA\Property(property="scope", type="string", example="openid email"),
 *                 @OA\Property(property="response_mode", type="string", example="query"),
 *                 @OA\Property(property="hosted_ui_domain", type="string", example="https://eu-north-1av8nmlbui.auth.eu-north-1.amazoncognito.com"),
 *                 @OA\Property(property="base_url", type="string", example="http://localhost"),
 *                 @OA\Property(property="environment", type="string", enum={"development", "production"}, example="development")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Configuration error",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string", example="Configuration error"),
 *             @OA\Property(property="message", type="string", example="Failed to load Cognito configuration")
 *         )
 *     )
 * )
 */