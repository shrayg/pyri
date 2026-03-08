<?php

use OpenApi\Annotations as OA;

/**
 * User Login API Endpoint
 * 
 * @OA\Post(
 *     path="/_user-login",
 *     operationId="userLogin",
 *     summary="User Login",
 *     description="Handles JWT token login and session creation. Called after successful OIDC authentication.",
 *     tags={"Authentication"},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"access_token", "email"},
 *             @OA\Property(
 *                 property="access_token",
 *                 type="string",
 *                 description="JWT access token from Cognito"
 *             ),
 *             @OA\Property(
 *                 property="email",
 *                 type="string",
 *                 format="email",
 *                 description="User email from OIDC profile"
 *             ),
 *             @OA\Property(
 *                 property="sub",
 *                 type="string",
 *                 description="Optional Cognito subject identifier"
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Login successful",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean"),
 *             @OA\Property(property="user_id", type="integer"),
 *             @OA\Property(property="email", type="string"),
 *             @OA\Property(property="token", type="string", description="JWT authentication token for future API calls"),
 *             @OA\Property(property="is_new_user", type="boolean", description="True if this is a newly created user"),
 *             @OA\Property(property="redirect_to", type="string", description="Recommended page to redirect to (home-new-user or home-app-user)"),
 *             @OA\Property(property="message", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing required fields",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Invalid token",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="error", type="string")
 *         )
 *     )
 * )
 */
class UserLoginEndpoint {}