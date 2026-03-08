<?php

use OpenApi\Annotations as OA;

/**
 * @OA\Schema(
 *     schema="User",
 *     type="object",
 *     @OA\Property(property="user_id", type="integer", example=1),
 *     @OA\Property(property="username", type="string", example="john_doe"),
 *     @OA\Property(property="email", type="string", format="email", example="john@example.com"),
 *     @OA\Property(property="first_name", type="string", example="John"),
 *     @OA\Property(property="last_name", type="string", example="Doe"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="last_login", type="string", format="date-time", nullable=true),
 *     @OA\Property(property="is_active", type="boolean", example=true),
 *     required={"user_id", "username", "email"}
 * )
 * 
 * @OA\Schema(
 *     schema="Book",
 *     type="object",
 *     @OA\Property(property="book_id", type="integer", example=1),
 *     @OA\Property(property="title", type="string", example="The Great Gatsby"),
 *     @OA\Property(property="author", type="string", example="F. Scott Fitzgerald"),
 *     @OA\Property(property="description", type="string", nullable=true),
 *     @OA\Property(property="isbn", type="string", nullable=true),
 *     @OA\Property(property="publication_year", type="integer", nullable=true, example=1925),
 *     @OA\Property(property="language", type="string", example="en"),
 *     @OA\Property(property="page_count", type="integer", nullable=true),
 *     @OA\Property(property="file_path", type="string"),
 *     @OA\Property(property="file_type", type="string", enum={"epub", "pdf", "txt", "mobi"}),
 *     @OA\Property(property="cover_image_path", type="string", nullable=true),
 *     @OA\Property(property="genres", type="array", @OA\Items(type="string")),
 *     @OA\Property(property="rating", type="number", format="float", minimum=0, maximum=5),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time"),
 *     required={"book_id", "title", "author", "language", "file_path", "file_type"}
 * )
 * 
 * @OA\Schema(
 *     schema="Pagination",
 *     type="object",
 *     @OA\Property(property="current_page", type="integer", example=1),
 *     @OA\Property(property="total_pages", type="integer", example=10),
 *     @OA\Property(property="total_items", type="integer", example=100),
 *     @OA\Property(property="items_per_page", type="integer", example=10),
 *     @OA\Property(property="has_next", type="boolean", example=true),
 *     @OA\Property(property="has_previous", type="boolean", example=false)
 * )
 * 
 * @OA\Schema(
 *     schema="Error",
 *     type="object",
 *     @OA\Property(property="success", type="boolean", example=false),
 *     @OA\Property(property="error", type="string", example="Invalid request parameters"),
 *     @OA\Property(property="code", type="string", example="BAD_REQUEST"),
 *     @OA\Property(property="details", type="object", nullable=true)
 * )
 * 
 * @OA\Schema(
 *     schema="Success",
 *     type="object",
 *     @OA\Property(property="success", type="boolean", example=true),
 *     @OA\Property(property="data", type="object", nullable=true, description="Response data varies by endpoint")
 * )
 * 
 * @OA\Schema(
 *     schema="WritingCategory",
 *     type="object",
 *     @OA\Property(property="category_id", type="integer", example=1),
 *     @OA\Property(property="name", type="string", example="Fiction"),
 *     @OA\Property(property="description", type="string"),
 *     @OA\Property(property="parent_id", type="integer", nullable=true),
 *     @OA\Property(property="created_at", type="string", format="date-time")
 * )
 * 
 * @OA\Schema(
 *     schema="WritingProject",
 *     type="object",
 *     @OA\Property(property="project_id", type="integer", example=1),
 *     @OA\Property(property="user_id", type="integer"),
 *     @OA\Property(property="title", type="string"),
 *     @OA\Property(property="content", type="string"),
 *     @OA\Property(property="category_id", type="integer"),
 *     @OA\Property(property="status", type="string", enum={"draft", "published", "archived"}),
 *     @OA\Property(property="word_count", type="integer"),
 *     @OA\Property(property="created_at", type="string", format="date-time"),
 *     @OA\Property(property="updated_at", type="string", format="date-time")
 * )
 * 
 * @OA\Schema(
 *     schema="PerformanceMetric",
 *     type="object",
 *     @OA\Property(property="metric_id", type="integer"),
 *     @OA\Property(property="metric_name", type="string"),
 *     @OA\Property(property="value", type="number"),
 *     @OA\Property(property="unit", type="string"),
 *     @OA\Property(property="timestamp", type="string", format="date-time")
 * )
 * 
 * @OA\Schema(
 *     schema="UsageAnalytics",
 *     type="object",
 *     @OA\Property(property="user_count", type="integer"),
 *     @OA\Property(property="active_sessions", type="integer"),
 *     @OA\Property(property="total_books_read", type="integer"),
 *     @OA\Property(property="total_writings_created", type="integer"),
 *     @OA\Property(property="period", type="string", example="daily"),
 *     @OA\Property(property="date", type="string", format="date")
 * )
 */