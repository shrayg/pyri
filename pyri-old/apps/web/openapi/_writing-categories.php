<?php

namespace Pyri\OpenAPI;

/**
 * Writing Categories API Endpoint
 * 
 * @OA\Get(
 *     path="/_writing-categories",
 *     summary="Get Writing Categories",
 *     description="Retrieve all available writing categories for organizing writing projects",
 *     tags={"Writing"},
 *     @OA\Response(
 *         response=200,
 *         description="Writing categories retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="categories",
 *                 type="array",
 *                 @OA\Items(ref="#/components/schemas/WritingCategory")
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=405,
 *         description="Method not allowed",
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
 *     path="/_writing-categories",
 *     summary="Create Writing Category",
 *     description="Create a new writing category",
 *     tags={"Writing"},
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"name"},
 *             @OA\Property(property="name", type="string", example="Technical Writing"),
 *             @OA\Property(property="description", type="string", example="Technical documentation and guides"),
 *             @OA\Property(property="parent_id", type="integer", nullable=true)
 *         )
 *     ),
 *     @OA\Response(
 *         response=201,
 *         description="Category created successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="category", ref="#/components/schemas/WritingCategory")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Invalid input",
 *         @OA\JsonContent(ref="#/components/schemas/Error")
 *     )
 * )
 */
class WritingCategoriesAnnotations {}