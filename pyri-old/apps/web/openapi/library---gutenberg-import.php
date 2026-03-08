<?php
/**
 * @OA\Post(
 *     path="/library---gutenberg-import",
 *     tags={"Library"},
 *     summary="Import a Project Gutenberg book",
 *     description="Download and import a book from Project Gutenberg into the user's library",
 *     operationId="importGutenbergBook",
 *     security={{"bearerAuth": {}}},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             type="object",
 *             required={"book_id", "title", "author", "epub_url"},
 *             @OA\Property(property="book_id", type="integer", description="Project Gutenberg book ID", example=1342),
 *             @OA\Property(property="title", type="string", description="Book title", example="Pride and Prejudice"),
 *             @OA\Property(property="author", type="string", description="Book author", example="Jane Austen"),
 *             @OA\Property(property="epub_url", type="string", description="URL to download the EPUB file", example="https://www.gutenberg.org/ebooks/1342.epub.images")
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Book successfully imported",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Book imported successfully"),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="book_id", type="integer", example=123),
 *                 @OA\Property(property="parsing_status", type="string", example="completed")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid import parameters",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Missing required parameters")
 *         )
 *     ),
 *     @OA\Response(
 *         response=409,
 *         description="Book already exists in library",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Book already exists in your library")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error during import",
 *         @OA\JsonContent(
 *             type="object",
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="message", type="string", example="Failed to download or import book")
 *         )
 *     )
 * )
 */
class LibraryGutenbergImport {}
?>