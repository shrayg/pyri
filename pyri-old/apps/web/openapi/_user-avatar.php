<?php

use OpenApi\Annotations as OA;

/**
 * User Avatar API Endpoint
 * 
 * @OA\Get(
 *     path="/_user-avatar",
 *     summary="Get User Avatar Image",
 *     description="Retrieve user's avatar image file. Returns the actual image binary data.",
 *     tags={"User"},
 *     @OA\Parameter(
 *         name="user_id",
 *         in="query",
 *         required=false,
 *         description="User ID to get avatar for (defaults to current user)",
 *         @OA\Schema(type="integer", minimum=1, default=1)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Avatar image retrieved successfully",
 *         @OA\MediaType(
 *             mediaType="image/*",
 *             @OA\Schema(type="string", format="binary")
 *         ),
 *         @OA\Header(
 *             header="Content-Type",
 *             description="MIME type of the image",
 *             @OA\Schema(type="string", example="image/jpeg")
 *         ),
 *         @OA\Header(
 *             header="Cache-Control",
 *             description="Cache control header",
 *             @OA\Schema(type="string", example="public, max-age=31536000")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid user ID or file type",
 *         @OA\MediaType(mediaType="text/plain", @OA\Schema(type="string"))
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="User or avatar not found",
 *         @OA\MediaType(mediaType="text/plain", @OA\Schema(type="string"))
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied",
 *         @OA\MediaType(mediaType="text/plain", @OA\Schema(type="string"))
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Internal server error",
 *         @OA\MediaType(mediaType="text/plain", @OA\Schema(type="string"))
 *     )
 * )
 */