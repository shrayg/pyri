<?php

namespace Pyri\OpenAPI;

/**
 * Library Search API Endpoint
 * 
 * @OA\Get(
 *     path="/library---search",
 *     operationId="librarySearch",
 *     summary="Search Library",
 *     description="Search for books in the library using various criteria",
 *     tags={"Library", "Search"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=false,
 *         description="Action to perform",
 *         @OA\Schema(type="string", enum={"search", "suggestions", "recent"}, default="search")
 *     ),
 *     @OA\Parameter(
 *         name="q",
 *         in="query",
 *         required=false,
 *         description="Search query",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="search_type",
 *         in="query",
 *         required=false,
 *         description="Search type",
 *         @OA\Schema(type="string", enum={"content", "notes", "mixed", "metadata"}, default="mixed")
 *     ),
 *     @OA\Parameter(
 *         name="book_ids",
 *         in="query",
 *         required=false,
 *         description="Comma-separated list of book IDs to search within",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="type",
 *         in="query",
 *         required=false,
 *         description="Type filter",
 *         @OA\Schema(type="string", enum={"all", "books", "articles", "pdf"}, default="all")
 *     ),
 *     @OA\Parameter(
 *         name="types",
 *         in="query",
 *         required=false,
 *         description="Multiple types filter (comma-separated)",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="genre",
 *         in="query",
 *         required=false,
 *         description="Filter by genre",
 *         @OA\Schema(type="string")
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
 *         @OA\Schema(type="number")
 *     ),
 *     @OA\Parameter(
 *         name="format",
 *         in="query",
 *         required=false,
 *         description="Format filter",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="sort",
 *         in="query",
 *         required=false,
 *         description="Sort by field",
 *         @OA\Schema(type="string", enum={"title", "author", "upload_date", "rating", "last_read"}, default="upload_date")
 *     ),
 *     @OA\Parameter(
 *         name="dir",
 *         in="query",
 *         required=false,
 *         description="Sort direction",
 *         @OA\Schema(type="string", enum={"ASC", "DESC"}, default="DESC")
 *     ),
 *     @OA\Parameter(
 *         name="page",
 *         in="query",
 *         required=false,
 *         description="Page number",
 *         @OA\Schema(type="integer", minimum=1, default=1)
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         required=false,
 *         description="Results per page",
 *         @OA\Schema(type="integer", minimum=1, maximum=20, default=8)
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Search results retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="query", type="string", example="Friedman"),
 *             @OA\Property(property="search_type", type="string", example="mixed"),
 *             @OA\Property(
 *                 property="book_ids",
 *                 type="array",
 *                 @OA\Items(type="integer"),
 *                 example={15, 23, 42}
 *             ),
 *             @OA\Property(
 *                 property="note_ids",
 *                 type="array",
 *                 @OA\Items(type="integer"),
 *                 example={1, 5, 12}
 *             ),
 *             @OA\Property(property="total_results", type="integer", example=3),
 *             @OA\Property(property="search_time_ms", type="number", example=6.47),
 *             @OA\Property(
 *                 property="pagination",
 *                 type="object",
 *                 @OA\Property(property="current_page", type="integer", example=1),
 *                 @OA\Property(property="per_page", type="integer", example=8),
 *                 @OA\Property(property="total", type="integer", example=3),
 *                 @OA\Property(property="total_pages", type="integer", example=1)
 *             ),
 *             @OA\Property(
 *                 property="filters",
 *                 type="object",
 *                 @OA\Property(property="type", type="string", example="all"),
 *                 @OA\Property(property="types", type="array", @OA\Items(type="string")),
 *                 @OA\Property(property="genre", type="array", @OA\Items(type="string")),
 *                 @OA\Property(property="author", type="string", example=""),
 *                 @OA\Property(property="rating", type="string", example=""),
 *                 @OA\Property(property="format", type="string", example=""),
 *                 @OA\Property(property="search", type="string", example="Friedman")
 *             ),
 *             @OA\Property(
 *                 property="sorting",
 *                 type="object",
 *                 @OA\Property(property="column", type="string", example="upload_date"),
 *                 @OA\Property(property="direction", type="string", example="DESC")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid search parameters",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */
class LibrarySearchAnnotations {}