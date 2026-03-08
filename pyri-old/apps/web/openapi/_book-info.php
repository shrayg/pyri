<?php
/**
 * @OA\Get(
 *     path="/_book-info",
 *     summary="Get book information",
 *     description="Retrieve detailed information about a specific book",
 *     operationId="getBookInfo",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(
 *             type="string",
 *             enum={"get", "cover"}
 *         ),
 *         description="Action to perform"
 *     ),
 *     @OA\Parameter(
 *         name="id",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="integer"),
 *         description="Book ID"
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book information retrieved successfully or book cover image",
 *         @OA\MediaType(
 *             mediaType="application/json",
 *             @OA\Schema(
 *                 @OA\Property(property="success", type="boolean", example=true),
 *                 @OA\Property(property="message", type="string", example=""),
 *                 @OA\Property(
 *                     property="data",
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=27),
 *                     @OA\Property(property="title", type="string", example="The Great Gatsby"),
 *                     @OA\Property(property="author", type="string", example="F. Scott Fitzgerald"),
 *                     @OA\Property(property="isbn", type="string", example="978-0-7432-7356-5"),
 *                     @OA\Property(property="format", type="string", example="EPUB"),
 *                     @OA\Property(property="category", type="string", example="Fiction"),
 *                     @OA\Property(property="cover_image", type="string", example="cover_27.jpg"),
 *                     @OA\Property(property="genre", type="string", example="Classic Literature"),
 *                     @OA\Property(property="rating", type="number", format="float", example=4.5),
 *                     @OA\Property(property="total_pages", type="integer", example=180),
 *                     @OA\Property(property="file_size", type="integer", example=1024000),
 *                     @OA\Property(property="description", type="string", example="A classic American novel"),
 *                     @OA\Property(property="book_type", type="string", example="novel"),
 *                     @OA\Property(property="upload_date", type="string", format="date-time"),
 *                     @OA\Property(property="has_drm", type="boolean", example=false),
 *                     @OA\Property(property="first_name", type="string", example="John"),
 *                     @OA\Property(property="last_name", type="string", example="Doe"),
 *                     @OA\Property(property="tags", type="array", @OA\Items(type="string")),
 *                     @OA\Property(property="progress_percentage", type="number", format="float"),
 *                     @OA\Property(property="last_read_at", type="string", format="date-time"),
 *                     @OA\Property(property="words_read", type="integer"),
 *                     @OA\Property(property="current_chapter_id", type="integer"),
 *                     @OA\Property(property="current_chapter_title", type="string"),
 *                     @OA\Property(property="total_reading_time_minutes", type="integer"),
 *                     @OA\Property(property="reading_speed_wpm", type="integer")
 *                 )
 *             )
 *         ),
 *         @OA\MediaType(
 *             mediaType="image/*",
 *             @OA\Schema(type="string", format="binary")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Authentication required",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Authentication required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Book not found",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Book not found")
 *         )
 *     )
 * )
 */

/**
 * @OA\Get(
 *     path="/_book-info",
 *     summary="Get book cover image",
 *     description="Retrieve the cover image for a specific book",
 *     operationId="getBookCover",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(
 *             type="string",
 *             enum={"cover"}
 *         ),
 *         description="Action to get cover image"
 *     ),
 *     @OA\Parameter(
 *         name="id",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="integer"),
 *         description="Book ID"
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book cover image",
 *         @OA\MediaType(
 *             mediaType="image/*",
 *             @OA\Schema(type="string", format="binary")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Authentication required"
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Cover image not found"
 *     )
 * )
 */