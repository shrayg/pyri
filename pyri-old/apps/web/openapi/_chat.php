<?php

use OpenAPI\Annotations as OA;

/**
 * @OA\Get(
 *     path="/_chat",
 *     operationId="getChatHistory",
 *     summary="Get conversation history",
 *     description="Retrieve conversation history for a given conversation key (supports book_123, writing_456, or general format)",
 *     tags={"Chat"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform (must be 'get_history')",
 *         @OA\Schema(type="string", enum={"get_history"})
 *     ),
 *     @OA\Parameter(
 *         name="key",
 *         in="query",
 *         required=true,
 *         description="Conversation key (e.g., 'book_123' or 'writing_456')",
 *         @OA\Schema(type="string")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Conversation history retrieved successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="conversation_key", type="string", example="book_123"),
 *                 @OA\Property(
 *                     property="messages",
 *                     type="array",
 *                     @OA\Items(
 *                         @OA\Property(property="role", type="string", enum={"user", "assistant"}),
 *                         @OA\Property(property="content", type="string"),
 *                         @OA\Property(property="timestamp", type="string", format="date-time")
 *                     )
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing required parameters",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied to resource",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=404,
 *         description="Conversation not found (returns empty messages array)",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="conversation_key", type="string"),
 *                 @OA\Property(property="messages", type="array", @OA\Items())
 *             )
 *         )
 *     )
 * )
 */

/**
 * @OA\Delete(
 *     path="/_chat",
 *     operationId="deleteBookChatHistory",
 *     summary="Delete book chat history",
 *     description="Delete all chat history for a specific book",
 *     tags={"Chat"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform (must be 'delete_book_chat_history')",
 *         @OA\Schema(type="string", enum={"delete_book_chat_history"})
 *     ),
 *     @OA\Parameter(
 *         name="book_id",
 *         in="query",
 *         required=true,
 *         description="Book ID to delete chat history for",
 *         @OA\Schema(type="integer")
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Chat history deleted successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(property="message", type="string", example="Chat history deleted successfully")
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - missing book_id",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied to this book",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=500,
 *         description="Server error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     )
 * )
 */

/**
 * @OA\Post(
 *     path="/_chat",
 *     operationId="sendChatMessage",
 *     summary="Send chat message",
 *     description="Send a chat message and get AI response. Supports book, writing, and general conversation types.",
 *     tags={"Chat"},
 *     security={{"bearerAuth":{}}},
 *     @OA\Parameter(
 *         name="action",
 *         in="query",
 *         required=true,
 *         description="Action to perform (must be 'send_message')",
 *         @OA\Schema(type="string", enum={"send_message"})
 *     ),
 *     @OA\RequestBody(
 *         required=true,
 *         @OA\JsonContent(
 *             required={"message"},
 *             @OA\Property(
 *                 property="message",
 *                 type="string",
 *                 description="The chat message to send",
 *                 minLength=1,
 *                 maxLength=2000,
 *                 example="What is the main theme of this book?"
 *             ),
 *             @OA\Property(
 *                 property="conversation_key",
 *                 type="string",
 *                 description="Optional conversation key. Auto-generated if not provided. Format: book_123, writing_456, or general_[user_id]",
 *                 example="book_123"
 *             ),
 *             @OA\Property(
 *                 property="conversation_type",
 *                 type="string",
 *                 enum={"book", "writing", "knowledge_graph", "general"},
 *                 description="Type of conversation",
 *                 example="book"
 *             ),
 *             @OA\Property(
 *                 property="context",
 *                 type="object",
 *                 description="Additional context for the conversation",
 *                 @OA\Property(property="entity_type", type="string", enum={"book", "writing"}, example="book"),
 *                 @OA\Property(property="entity_id", type="integer", example=123),
 *                 @OA\Property(property="cursor_position", type="integer", description="Current cursor position in writing project (for writing conversations)", example=0),
 *                 @OA\Property(
 *                     property="metadata",
 *                     type="object",
 *                     description="Additional metadata"
 *                 )
 *             ),
 *             @OA\Property(
 *                 property="options",
 *                 type="object",
 *                 description="Chat options",
 *                 @OA\Property(property="max_chunks", type="integer", example=5),
 *                 @OA\Property(property="include_citations", type="boolean", example=true),
 *                 @OA\Property(property="temperature", type="number", format="float", example=0.7)
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=200,
 *         description="Chat message processed successfully",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=true),
 *             @OA\Property(
 *                 property="data",
 *                 type="object",
 *                 @OA\Property(property="response", type="string", description="AI response"),
 *                 @OA\Property(property="conversation_key", type="string", example="book_123"),
 *                 @OA\Property(
 *                     property="scene_checkpoints",
 *                     type="array",
 *                     description="List of scene checkpoints associated with the highlight",
 *                     @OA\Items(type="object")
 *                 ),
 *                 @OA\Property(property="scene_completed", type="boolean", description="Indicates if the scene is completed"),
 *                 @OA\Property(property="new_objective", type="string", nullable=true, description="New reading objective suggested by AI if applicable"),
 *                 @OA\Property(
 *                     property="usage",
 *                     type="object",
 *                     @OA\Property(property="response_time_ms", type="number", format="float")
 *                 )
 *             )
 *         )
 *     ),
 *     @OA\Response(
 *         response=400,
 *         description="Bad request - validation error",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=403,
 *         description="Access denied to resource",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     ),
 *     @OA\Response(
 *         response=429,
 *         description="Rate limit exceeded",
 *         @OA\JsonContent(
 *             @OA\Property(property="success", type="boolean", example=false),
 *             @OA\Property(property="error", type="string")
 *         )
 *     )
 * )
 */