<?php

use OpenApi\Annotations as OA;

/**
 * Book Media API Endpoint - Serve book covers and content images
 * 
 * @OA\Get(
 *     path="/book-media",
 *     summary="Serve book media files (covers and content images)",
 *     description="Secure endpoint for serving book covers and EPUB content images with proper access control",
 *     tags={"Media"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="book_id", 
 *         in="query",
 *         required=true,
 *         description="Book ID",
 *         @OA\Schema(type="integer", minimum=1)
 *     ),
 *     @OA\Parameter(
 *         name="type",
 *         in="query", 
 *         required=false,
 *         description="Media type to serve",
 *         @OA\Schema(type="string", enum={"cover", "content"}, default="cover")
 *     ),
 *     @OA\Parameter(
 *         name="file",
 *         in="query",
 *         required=false,
 *         description="File name (required for content type)",
 *         @OA\Schema(type="string", pattern="^[a-zA-Z0-9._-]+\.(png|jpg|jpeg|gif|svg|webp)$")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Media file served successfully",
 *         @OA\MediaType(
 *             mediaType="image/jpeg",
 *             @OA\Schema(type="string", format="binary")
 *         ),
 *         @OA\MediaType(
 *             mediaType="image/png", 
 *             @OA\Schema(type="string", format="binary")
 *         ),
 *         @OA\MediaType(
 *             mediaType="image/gif",
 *             @OA\Schema(type="string", format="binary")
 *         )
 *     ),
 *     @OA\Response(
 *         response=304,
 *         description="Not modified (cached)"
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Media not found or access denied",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */
?>