<?php

use OpenApi\Annotations as OA;

/**
 * @OA\Info(
 *     title="Pyri Web System API",
 *     description="API for the Pyri reading and writing platform",
 *     version="1.0.0"
 * )
 * @OA\Server(
 *     url="/api",
 *     description="API Server"
 * )
 * @OA\SecurityScheme(
 *     securityScheme="bearerAuth",
 *     type="http",
 *     scheme="bearer",
 *     bearerFormat="JWT"
 * )
 * @OA\Tag(
 *     name="Library",
 *     description="Library management operations"
 * )
 * @OA\Tag(
 *     name="User",
 *     description="User profile and authentication operations"
 * )
 * @OA\Tag(
 *     name="Writing",
 *     description="Writing categories and projects operations"
 * )
 * @OA\Tag(
 *     name="Admin",
 *     description="Administrative operations"
 * )
 * @OA\Tag(
 *     name="Onboarding",
 *     description="User onboarding operations"
 * )
 * @OA\Tag(
 *     name="Search",
 *     description="Search and discovery operations"
 * )
 * @OA\Tag(
 *     name="Settings",
 *     description="User settings and preferences"
 * )
 */