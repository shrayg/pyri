<?php
/**
 * @OA\Get(
 *     path="/library---gutenberg-search",
 *     tags={"Library"},
 *     summary="Search Project Gutenberg books",
 *     description="Search for books in the Project Gutenberg catalog with various filters",
 *     operationId="searchGutenbergBooks",
 *     security={{"bearerAuth": {}}},
 *     @OA\Parameter(
 *         name="title",
 *         description="Book title to search for",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="author",
 *         description="Author name to search for",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="subject",
 *         description="Subject or topic to search for",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Parameter(
 *         name="language",
 *         description="Language filter",
 *         in="query",
 *         required=false,
 *         @OA\Schema(type="string", default="en")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Successful search results",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="results",
 *                 type="array",
 *                 @OA\Items(
 *                     type="object",
 *                     @OA\Property(property="id", type="integer", example=1342),
 *                     @OA\Property(property="title", type="string", example="Pride and Prejudice"),
 *                     @OA\Property(property="author", type="string", example="Jane Austen"),
 *                     @OA\Property(property="subject", type="string", example="Fiction"),
 *                     @OA\Property(property="language", type="string", example="English"),
 *                     @OA\Property(property="cover_image", type="string", nullable=true),
 *                     @OA\Property(property="epub_url", type="string", example="https://www.gutenberg.org/ebooks/1342.epub.images"),
 *                     @OA\Property(property="download_count", type="integer", example=12345),
 *                     @OA\Property(property="subjects", type="array", @OA\Items(type="string")),
 *                     @OA\Property(property="bookshelves", type="array", @OA\Items(type="string")),
 *                     @OA\Property(property="already_imported", type="boolean", example=false)
 *                 )
 *             ),
 *             @OA\Property(property="total_count", type="integer", example=156)
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid search parameters",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="At least one search parameter is required")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error during search",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Search service unavailable")
 *         )
 *     )
 * )
 */
class LibraryGutenbergSearch {}
?>