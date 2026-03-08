<?php

use OpenApi\Annotations as OA;

/**
 * Library API Endpoint - Action-based API for library operations
 * 
 * @OA\Get(
 *     path="/library---",
 *     summary="List library books with filtering and pagination",
 *     description="Retrieve books from user's library with support for filtering by type, genre, author, rating and sorting. Uses action=list parameter.",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action", 
 *         in="query",
 *         required=true,
 *         description="Action to perform - use 'list' for book listing",
 *         @OA\Schema(type="string", enum={"list"})
 *     ),
 *     @OA\Parameter(
 *         name="page",
 *         in="query", 
 *         required=false,
 *         description="Page number for pagination",
 *         @OA\Schema(type="integer", minimum=1, default=1)
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         required=false, 
 *         description="Items per page",
 *         @OA\Schema(type="integer", minimum=1, maximum=20, default=8)
 *     ),
 *     @OA\Parameter(
 *         name="type",
 *         in="query",
 *         required=false,
 *         description="Filter by single content type",
 *         @OA\Schema(type="string", enum={"all", "books", "articles", "pdf"})
 *     ),
 *     @OA\Parameter(
 *         name="types",
 *         in="query",
 *         required=false,
 *         description="Multiple types as comma-separated string for checkbox filtering",
 *         @OA\Schema(type="string", example="book,article,pdf")
 *     ),
 *     @OA\Parameter(
 *         name="genre",
 *         in="query", 
 *         required=false,
 *         description="Filter by genre (can be comma-separated for multiple genres)",
 *         @OA\Schema(type="string", example="Fiction,Science Fiction")
 *     ),
 *     @OA\Parameter(
 *         name="author",
 *         in="query",
 *         required=false,
 *         description="Filter by author",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="rating",
 *         in="query",
 *         required=false,
 *         description="Minimum rating filter",
 *         @OA\Schema(type="number", minimum=0, maximum=5)
 *     ),
 *     @OA\Parameter(
 *         name="sort",
 *         in="query",
 *         required=false,
 *         description="Sort field",
 *         @OA\Schema(type="string", enum={"title", "author", "rating", "added_date"}, default="added_date")
 *     ),
 *     @OA\Parameter(
 *         name="order",
 *         in="query",
 *         required=false,
 *         description="Sort order",
 *         @OA\Schema(type="string", enum={"asc", "desc"}, default="desc")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Successful operation",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(
 *                     property="book_ids",
 *                     type="array",
 *                     description="Array of book IDs",
 *                     @OA\Items(type="integer")
 *                 ),
 *                 @OA\Property(
 *                     property="pagination",
 *                     ref="#/components/schemas/Pagination"
 *                 ),
 *                 @OA\Property(
 *                     property="filters",
 *                     type="object",
 *                     description="Applied filters"
 *                 ),
 *                 @OA\Property(
 *                     property="sorting", 
 *                     type="object",
 *                     description="Applied sorting"
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 * 
 * @OA\Post(
 *     path="/library---",
 *     summary="Add a new book to the library",
 *     description="Add a book to user's library. Uses action=add parameter.",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             type="object",
 *             required={"action", "book_id"},
 *             @OA\Property(property="action", type="string", enum={"add"}),
 *             @OA\Property(property="book_id", type="integer", description="ID of the book to add")
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book added successfully",
 *         @OA\JsonContent(ref="#/components/schemas/Success")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 * 
 * @OA\Delete(
 *     path="/library---",
 *     summary="Remove a book from the library",
 *     description="Remove a book from user's library. Uses action=remove parameter.",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             type="object",
 *             required={"action", "book_id"},
 *             @OA\Property(property="action", type="string", enum={"remove"}),
 *             @OA\Property(property="book_id", type="integer", description="ID of the book to remove")
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book removed successfully",
 *         @OA\JsonContent(ref="#/components/schemas/Success")
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 * 
 * @OA\Post(
 *     path="/library---",
 *     summary="Upload a book file to the library",
 *     description="Upload a book file (EPUB, PDF, TXT, MOBI, AZW3) to user's library. Uses action=upload parameter.",
 *     operationId="libraryUpload",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform - use 'upload' for file upload",
 *         @OA\Schema(type="string", enum={"upload"})
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\MediaType(
 *             mediaType="multipart/form-data",
 *             @OA\Schema(
 *                 type="object",
 *                 required={"book_file", "title"},
 *                 @OA\Property(
 *                     property="book_file",
 *                     type="string",
 *                     format="binary",
 *                     description="Book file to upload (EPUB, PDF, TXT, MOBI, AZW3)"
 *                 ),
 *                 @OA\Property(
 *                     property="title",
 *                     type="string",
 *                     description="Book title"
 *                 ),
 *                 @OA\Property(
 *                     property="author",
 *                     type="string",
 *                     description="Book author (optional)"
 *                 ),
 *                 @OA\Property(
 *                     property="genre",
 *                     type="string",
 *                     description="Book genre (optional)"
 *                 ),
 *                 @OA\Property(
 *                     property="description",
 *                     type="string",
 *                     description="Book description (optional)"
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book uploaded successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Book uploaded successfully. Content parsing started in background."),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="book_id", type="integer", example=42),
 *                 @OA\Property(property="parsing_status", type="string", enum={"pending", "processing", "completed", "failed"}, example="pending")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Invalid file or missing required fields",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=413,
 *         description="File too large (max 512MB)",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 *
 * @OA\Delete(
 *     path="/library---",
 *     summary="Remove a book from user's library",
 *     description="Removes a book from user's library by soft deleting the user_book_access record. The book remains in the system but is no longer accessible to this user. This allows per-user deletion without affecting other users' access. Uses action=soft_delete parameter.",
 *     tags={"Library"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform - use 'soft_delete' for removing book from user's library",
 *         @OA\Schema(type="string", enum={"soft_delete"})
 *     ),
 *     @OA\Parameter(
 *         name="book_id",
 *         in="query",
 *         required=true,
 *         description="ID of the book to remove/delete",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book removed successfully",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Book 'The Great Gatsby' has been removed from your library"),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="book_id", type="integer", example=16)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - Book ID required",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=401,
 *         description="Unauthorized - Authentication required",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Book not found or access denied",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */