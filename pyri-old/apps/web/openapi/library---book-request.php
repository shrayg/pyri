<?php

use OpenApi\Annotations as OA;

/**
 * Book Request API Endpoint - Submit book requests to the library
 * 
 * @OA\Post(
 *     path="/library---book-request",
 *     summary="Submit a book request",
 *     description="Submit a request for a book to be added to the library",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\MediaType(
 *             mediaType="multipart/form-data",
 *             @OA\Schema(
 *                 type="object",
 *                 required={"title", "author"},
 *                 @OA\Property(
 *                     property="title",
 *                     type="string",
 *                     description="Requested book title"
 *                 ),
 *                 @OA\Property(
 *                     property="author",
 *                     type="string",
 *                     description="Requested book author"
 *                 ),
 *                 @OA\Property(
 *                     property="genre",
 *                     type="string",
 *                     description="Book genre (optional)"
 *                 ),
 *                 @OA\Property(
 *                     property="isbn",
 *                     type="string",
 *                     description="Book ISBN (optional)"
 *                 ),
 *                 @OA\Property(
 *                     property="notes",
 *                     type="string",
 *                     description="Additional notes or comments (optional)"
 *                 ),
 *                 @OA\Property(
 *                     property="reason",
 *                     type="string",
 *                     description="Reason for request (optional)"
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book request submitted successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Your book request has been submitted successfully! An admin will review your request.")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Missing required fields or duplicate request",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Title and author are required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Authentication required",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */