<?php
/**
 * OpenAPI Schema definitions for core entities
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use cebe\openapi\spec\Schema;

class OpenAPISchemas {
    /**
     * User schema (excluding sensitive fields)
     */
    public static function getUserSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'user_id' => ['type' => 'integer'],
                'username' => ['type' => 'string'],
                'email' => ['type' => 'string', 'format' => 'email'],
                'first_name' => ['type' => 'string'],
                'last_name' => ['type' => 'string'],
                'created_at' => ['type' => 'string', 'format' => 'date-time'],
                'last_login' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                'is_active' => ['type' => 'boolean']
            ],
            'required' => ['user_id', 'username', 'email']
        ]);
    }

    /**
     * Book schema
     */
    public static function getBookSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'book_id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'author' => ['type' => 'string'],
                'description' => ['type' => 'string', 'nullable' => true],
                'isbn' => ['type' => 'string', 'nullable' => true],
                'publication_year' => ['type' => 'integer', 'nullable' => true],
                'language' => ['type' => 'string'],
                'page_count' => ['type' => 'integer', 'nullable' => true],
                'file_path' => ['type' => 'string'],
                'file_type' => ['type' => 'string', 'enum' => ['epub', 'pdf', 'txt', 'mobi']],
                'cover_image_path' => ['type' => 'string', 'nullable' => true],
                'created_at' => ['type' => 'string', 'format' => 'date-time'],
                'updated_at' => ['type' => 'string', 'format' => 'date-time']
            ],
            'required' => ['book_id', 'title', 'author', 'language', 'file_path', 'file_type']
        ]);
    }

    /**
     * Note schema
     */
    public static function getNoteSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'note_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'book_id' => ['type' => 'integer'],
                'chapter_id' => ['type' => 'integer', 'nullable' => true],
                'content' => ['type' => 'string'],
                'note_type' => ['type' => 'string', 'enum' => ['annotation', 'highlight', 'bookmark']],
                'position_start' => ['type' => 'integer', 'nullable' => true],
                'position_end' => ['type' => 'integer', 'nullable' => true],
                'created_at' => ['type' => 'string', 'format' => 'date-time'],
                'updated_at' => ['type' => 'string', 'format' => 'date-time']
            ],
            'required' => ['note_id', 'user_id', 'book_id', 'content', 'note_type']
        ]);
    }

    /**
     * Writing schema
     */
    public static function getWritingSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'writing_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'content' => ['type' => 'string'],
                'writing_type' => ['type' => 'string', 'enum' => ['essay', 'research', 'creative', 'analysis']],
                'status' => ['type' => 'string', 'enum' => ['draft', 'published', 'archived']],
                'word_count' => ['type' => 'integer'],
                'created_at' => ['type' => 'string', 'format' => 'date-time'],
                'updated_at' => ['type' => 'string', 'format' => 'date-time']
            ],
            'required' => ['writing_id', 'user_id', 'title', 'content', 'writing_type', 'status']
        ]);
    }

    /**
     * Common error response schema
     */
    public static function getErrorSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'error' => ['type' => 'boolean', 'example' => true],
                'message' => ['type' => 'string'],
                'code' => ['type' => 'integer', 'nullable' => true],
                'details' => ['type' => 'object', 'nullable' => true]
            ],
            'required' => ['error', 'message']
        ]);
    }

    /**
     * Success response schema
     */
    public static function getSuccessSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'success' => ['type' => 'boolean', 'example' => true],
                'data' => ['type' => 'object', 'nullable' => true],
                'message' => ['type' => 'string', 'nullable' => true]
            ],
            'required' => ['success']
        ]);
    }

    /**
     * Pagination schema
     */
    public static function getPaginationSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'page' => ['type' => 'integer'],
                'limit' => ['type' => 'integer'],
                'total' => ['type' => 'integer'],
                'totalPages' => ['type' => 'integer']
            ],
            'required' => ['page', 'limit', 'total', 'totalPages']
        ]);
    }

    /**
     * Paginated response schema
     */
    public static function getPaginatedResponseSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'success' => ['type' => 'boolean', 'example' => true],
                'data' => [
                    'type' => 'object',
                    'properties' => [
                        'items' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'pagination' => ['$ref' => '#/components/schemas/Pagination']
                    ]
                ],
                'message' => ['type' => 'string', 'nullable' => true]
            ],
            'required' => ['success', 'data']
        ]);
    }

    /**
     * Library book item schema
     */
    public static function getLibraryBookSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'author' => ['type' => 'string'],
                'cover' => ['type' => 'string', 'nullable' => true],
                'genre' => ['type' => 'string', 'nullable' => true],
                'type' => ['type' => 'string', 'enum' => ['book', 'article', 'essay', 'research']],
                'progress' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
                'rating' => ['type' => 'number', 'nullable' => true, 'minimum' => 0, 'maximum' => 5],
                'isNew' => ['type' => 'boolean'],
                'lastRead' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true],
                'uploadDate' => ['type' => 'string', 'format' => 'date-time'],
                'format' => ['type' => 'string', 'enum' => ['epub', 'pdf', 'txt', 'mobi']]
            ],
            'required' => ['id', 'title', 'author', 'type', 'progress', 'isNew', 'uploadDate', 'format']
        ]);
    }

    /**
     * User preferences schema
     */
    public static function getUserPreferencesSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'theme' => ['type' => 'string', 'enum' => ['light', 'dark', 'auto']],
                'notifications' => ['type' => 'boolean'],
                'newsletter' => ['type' => 'boolean'],
                'language' => ['type' => 'string'],
                'readingPaceLevel' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'fontSize' => ['type' => 'string', 'enum' => ['small', 'medium', 'large', 'extra-large']],
                'fontFamily' => ['type' => 'string'],
                'lineSpacing' => ['type' => 'number']
            ]
        ]);
    }

    /**
     * Reading progress schema
     */
    public static function getReadingProgressSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'book_id' => ['type' => 'integer'],
                'user_id' => ['type' => 'integer'],
                'current_page' => ['type' => 'integer'],
                'total_pages' => ['type' => 'integer'],
                'progress_percentage' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
                'reading_time_minutes' => ['type' => 'integer'],
                'last_read_at' => ['type' => 'string', 'format' => 'date-time'],
                'completed' => ['type' => 'boolean'],
                'completed_at' => ['type' => 'string', 'format' => 'date-time', 'nullable' => true]
            ],
            'required' => ['book_id', 'user_id', 'current_page', 'total_pages', 'progress_percentage', 'completed']
        ]);
    }

    /**
     * Chat message schema
     */
    public static function getChatMessageSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'string'],
                'conversation_id' => ['type' => 'string'],
                'role' => ['type' => 'string', 'enum' => ['user', 'assistant', 'system']],
                'content' => ['type' => 'string'],
                'timestamp' => ['type' => 'string', 'format' => 'date-time'],
                'metadata' => ['type' => 'object', 'nullable' => true]
            ],
            'required' => ['id', 'conversation_id', 'role', 'content', 'timestamp']
        ]);
    }

    /**
     * Common filter parameters schema
     */
    public static function getFilterParamsSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'search' => ['type' => 'string', 'description' => 'Search query'],
                'filter' => ['type' => 'object', 'description' => 'Filter conditions'],
                'sort' => ['type' => 'string', 'description' => 'Sort field'],
                'order' => ['type' => 'string', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
                'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20]
            ]
        ]);
    }

    /**
     * ID parameter schema
     */
    public static function getIdParamSchema(): Schema {
        return new Schema([
            'type' => 'integer',
            'minimum' => 1,
            'description' => 'Unique identifier'
        ]);
    }

    /**
     * Genre schema
     */
    public static function getGenreSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'name' => ['type' => 'string'],
                'slug' => ['type' => 'string'],
                'description' => ['type' => 'string', 'nullable' => true],
                'book_count' => ['type' => 'integer']
            ],
            'required' => ['id', 'name', 'slug']
        ]);
    }

    /**
     * Statistics schema  
     */
    public static function getStatisticsSchema(): Schema {
        return new Schema([
            'type' => 'object',
            'properties' => [
                'total_books' => ['type' => 'integer'],
                'books_read' => ['type' => 'integer'],
                'reading_time_hours' => ['type' => 'number'],
                'notes_created' => ['type' => 'integer'],
                'writings_created' => ['type' => 'integer'],
                'current_streak_days' => ['type' => 'integer'],
                'longest_streak_days' => ['type' => 'integer']
            ]
        ]);
    }
}