<?php
/**
 * OpenAPI annotations for Bug Reports Admin API
 * This file contains ONLY OpenAPI annotations - no actual API logic
 */

use OpenApi\Annotations as OA;

/**
 * @OA\Get(
 *     path="/admin-bug-reports---",
 *     summary="List bug reports",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"list"}),
 *         description="Action to perform"
 *     ),
 *     @OA\Parameter(
 *         name="page",
 *         in="query",
 *         @OA\Schema(type="integer", default=1),
 *         description="Page number"
 *     ),
 *     @OA\Parameter(
 *         name="limit",
 *         in="query",
 *         @OA\Schema(type="integer", default=25),
 *         description="Items per page"
 *     ),
 *     @OA\Parameter(
 *         name="search",
 *         in="query",
 *         @OA\Schema(type="string"),
 *         description="Search term"
 *     ),
 *     @OA\Parameter(
 *         name="status",
 *         in="query",
 *         @OA\Schema(type="string", enum={"all", "unchecked", "unresolved", "active", "resolved"}),
 *         description="Filter by bug status"
 *     ),
 *     @OA\Parameter(
 *         name="sort",
 *         in="query",
 *         @OA\Schema(type="string", default="created_at"),
 *         description="Sort column"
 *     ),
 *     @OA\Parameter(
 *         name="dir",
 *         in="query",
 *         @OA\Schema(type="string", enum={"ASC", "DESC"}, default="DESC"),
 *         description="Sort direction"
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="List of bug reports",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(
 *                     property="bug_reports",
 *                     type="array",
 *                     @OA\Items(ref="#/components/schemas/BugReport")
 *                 ),
 *                 @OA\Property(
 *                     property="pagination",
 *                     type="object",
 *                     @OA\Property(property="current_page", type="integer"),
 *                     @OA\Property(property="per_page", type="integer"),
 *                     @OA\Property(property="total", type="integer"),
 *                     @OA\Property(property="total_pages", type="integer")
 *                 )
 *             )
 *         )
 *     )
 * )
 */

/**
 * @OA\Get(
 *     path="/admin-bug-reports---",
 *     summary="Get a specific bug report",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"get"}),
 *         description="Action to perform"
 *     ),
 *     @OA\Parameter(
 *         name="id",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="integer"),
 *         description="Bug report ID"
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Bug report details",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="data", ref="#/components/schemas/BugReport")
 *         )
 *     )
 * )
 */

/**
 * @OA\Post(
 *     path="/admin-bug-reports---",
 *     summary="Create a new bug report",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"create"}),
 *         description="Action to perform"
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/BugReportCreate")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Bug report created",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string"),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="id", type="integer")
 *             )
 *         )
 *     )
 * )
 */

/**
 * @OA\Put(
 *     path="/admin-bug-reports---",
 *     summary="Update a bug report",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"update"}),
 *         description="Action to perform"
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(ref="#/components/schemas/BugReportUpdate")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Bug report updated",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string")
 *         )
 *     )
 * )
 */

/**
 * @OA\Delete(
 *     path="/admin-bug-reports---",
 *     summary="Delete a bug report",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"delete"}),
 *         description="Action to perform"
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             @OA\Property(property="id", type="integer", example=1)
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Bug report deleted",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string")
 *         )
 *     )
 * )
 */

/**
 * @OA\Get(
 *     path="/admin-bug-reports---",
 *     summary="Get bug report statistics",
 *     tags={"Admin - Bug Reports"},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         @OA\Schema(type="string", enum={"stats"}),
 *         description="Action to perform"
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Bug report statistics",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="total", type="integer"),
 *                 @OA\Property(property="unchecked", type="integer"),
 *                 @OA\Property(property="unresolved", type="integer"),
 *                 @OA\Property(property="active", type="integer"),
 *                 @OA\Property(property="resolved", type="integer")
 *             )
 *         )
 *     )
 * )
 */

/**
 * @OA\Schema(
 *     schema="BugReport",
 *     type="object",
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="name", type="string", example="TOC Mismatch - Book #15"),
 *     @OA\Property(property="short_summary", type="string", example="Table of contents doesn't match actual book structure"),
 *     @OA\Property(property="full_description", type="string", example="Detailed description of the bug..."),
 *     @OA\Property(
 *         property="metadata",
 *         type="object",
 *         @OA\Property(property="user_id", type="integer", example=1),
 *         @OA\Property(property="book_id", type="integer", example=15)
 *     ),
 *     @OA\Property(property="screenshot_path", type="string", example="/uploads/bug-screenshots/book-15-20231028.png"),
 *     @OA\Property(property="url", type="string", example="http://localhost/reading-interface?book_id=15"),
 *     @OA\Property(property="bug_status", type="string", enum={"unchecked", "unresolved", "active", "resolved"}, example="unchecked"),
 *     @OA\Property(property="resolution_summary", type="string", nullable=true),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 */

/**
 * @OA\Schema(
 *     schema="BugReportCreate",
 *     type="object",
 *     required={"name"},
 *     @OA\Property(property="name", type="string", example="TOC Mismatch - Book #15"),
 *     @OA\Property(property="short_summary", type="string", nullable=true),
 *     @OA\Property(property="full_description", type="string", nullable=true),
 *     @OA\Property(property="metadata", type="object", nullable=true),
 *     @OA\Property(property="screenshot_path", type="string", nullable=true),
 *     @OA\Property(property="url", type="string", nullable=true),
 *     @OA\Property(property="bug_status", type="string", enum={"unchecked", "unresolved", "active", "resolved"}, default="unchecked"),
 *     @OA\Property(property="resolution_summary", type="string", nullable=true)
 * )
 */

/**
 * @OA\Schema(
 *     schema="BugReportUpdate",
 *     type="object",
 *     required={"id", "name"},
 *     @OA\Property(property="id", type="integer", example=1),
 *     @OA\Property(property="name", type="string", example="TOC Mismatch - Book #15"),
 *     @OA\Property(property="short_summary", type="string", nullable=true),
 *     @OA\Property(property="full_description", type="string", nullable=true),
 *     @OA\Property(property="metadata", type="object", nullable=true),
 *     @OA\Property(property="screenshot_path", type="string", nullable=true),
 *     @OA\Property(property="url", type="string", nullable=true),
 *     @OA\Property(property="bug_status", type="string", enum={"unchecked", "unresolved", "active", "resolved"}),
 *     @OA\Property(property="resolution_summary", type="string", nullable=true)
 * )
 */
