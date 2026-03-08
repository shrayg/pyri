<?php

/**
 * @OA\Get(
 *     path="/settings-user-profile-preferences---",
 *     tags={"User"},
 *     security={{"bearerAuth":{}}},
 *     summary="Get User Profile Preferences",
 *     description="Retrieve user's profile preferences including reading settings, notifications, and display options",
 *     @OA\Response(
 *         response=200,
 *         description="User preferences retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="theme", type="string", example="light"),
 *                 @OA\Property(property="fontSize", type="integer", example=16),
 *                 @OA\Property(property="fontFamily", type="string", example="Inter"),
 *                 @OA\Property(property="lineSpacing", type="number", example=1.5),
 *                 @OA\Property(property="notifications", type="boolean", example=true),
 *                 @OA\Property(property="autoSave", type="boolean", example=true)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 *
 * @OA\Post(
 *     path="/settings-user-profile-preferences---",
 *     tags={"User"},
 *     security={{"bearerAuth":{}}},
 *     summary="Save User Profile Preferences",
 *     description="Save or update user's profile preferences including reading settings and display options",
 *     @OA\RequestBody(
 *         required=true,
 *         description="User preferences to save",
 *         @OA\JsonContent(
 *             @OA\Property(property="theme", type="string", enum={"light", "dark", "sepia"}, description="Reading theme"),
 *             @OA\Property(property="fontSize", type="integer", minimum=10, maximum=24, description="Font size in pixels"),
 *             @OA\Property(property="fontFamily", type="string", description="Font family name"),
 *             @OA\Property(property="lineSpacing", type="number", minimum=1.0, maximum=3.0, description="Line spacing multiplier"),
 *             @OA\Property(property="lineWidth", type="string", enum={"narrow", "medium", "wide"}, description="Reading line width"),
 *             @OA\Property(property="notifications", type="boolean", description="Enable notifications"),
 *             @OA\Property(property="autoSave", type="boolean", description="Enable auto-save")
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Preferences saved successfully",
 *         @OA\JsonContent(ref="#/components/schemas/Success")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - invalid preference values",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */

?>