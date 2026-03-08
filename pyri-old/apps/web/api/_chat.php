<?php

/**
 * Chat API Endpoint - Proxy to Journey 2 AI Service
 *
 * This endpoint communicates with the Journey 2 AI service (Python/FastAPI)
 * using the DSPyClient for chat and direct curl for history/delete.
 *
 * GET /api/_chat?action=get_history&key=book_123
 * - Retrieves conversation history from AI service PostgreSQL store
 * - Returns messages with roles (human/ai) and markdown-to-HTML converted content
 *
 * POST /api/_chat?action=send_message
 * - Sends chat message to AI service chat agent
 * - Books: Builds Journey 2 ChatRequest with book context
 * - Writing: Routes to AI service (writing support planned)
 * - General: Routes to AI service (general support planned)
 * - Returns AI response with markdown-to-HTML conversion for display
 *
 * Request Body (for send_message):
 * {
 *   "message": "What is the main theme of this book?",
 *   "conversation_key": "book_123",
 *   "conversation_type": "book|writing|general",
 *   "context": {
 *     "entity_type": "book",
 *     "entity_id": 123,
 *     "chapter_number": 1,
 *     "highlighted_text": "..."
 *   }
 * }
 *
 * DELETE /api/_chat?action=delete_book_chat_history&book_id=123
 * - Deletes chat history for a user+book via AI service
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/shared/db.inc.php';
require_once __DIR__ . '/shared/jwt-auth.inc.php';
require_once __DIR__ . '/shared/event_logger.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../components/auth/ResourceAccessControl.php';
require_once __DIR__ . '/../components/journey2/DSPyClient.php';

use Pyri\Journey2\DSPyClient;

// Parsedown available through main vendor autoload

/**
 * Make a direct HTTP request to the AI service for history/delete operations.
 * Uses curl since DSPyClient only supports POST (chat endpoint).
 *
 * @param string $method HTTP method (GET, DELETE)
 * @param string $endpoint API endpoint path (e.g., '/chat/history/1')
 * @param array|null $queryParams Optional query parameters
 * @return array Decoded JSON response
 * @throws \Exception On request failure
 */
function callAiService(string $method, string $endpoint, ?array $queryParams = null): array {
    $url = rtrim(DSPY_SERVICE_URL, '/') . $endpoint;

    if ($queryParams) {
        $url .= '?' . http_build_query($queryParams);
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
    ]);

    if ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        throw new \Exception("AI service connection failed: $error", 502);
    }

    if ($httpCode >= 400) {
        $decoded = json_decode($response, true);
        $detail = $decoded['detail'] ?? 'AI service error';
        if (is_array($detail)) {
            $detail = json_encode($detail);
        }
        throw new \Exception($detail, $httpCode);
    }

    return json_decode($response, true) ?? [];
}

/**
 * Convert markdown content to HTML using Parsedown.
 */
function markdownToHtml(string $content): string {
    if (empty($content)) {
        return $content;
    }
    $parsedown = new Parsedown();
    $parsedown->setSafeMode(true);
    return $parsedown->text($content);
}

$start_time = microtime(true);

try {
    // Authenticate user
    $userId = JWTAuth::requireAuth();

    // Get action parameter
    $action = $_GET['action'] ?? $_POST['action'] ?? null;

    if (!$action) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Action parameter is required']);
        exit;
    }

    // Initialize access control
    $accessControl = new ResourceAccessControl();

    // Handle different actions
    switch ($action) {
        case 'get_history':
            handleGetHistory($userId, $accessControl);
            break;
        case 'send_message':
            handleSendMessage($userId, $accessControl, $start_time);
            break;
        case 'delete_book_chat_history':
            handleDeleteBookChatHistory($userId, $accessControl);
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action: ' . $action]);
            exit;
    }

} catch (Exception $e) {
    flog(LEVEL_ERROR, "Chat API error: " . $e->getMessage(), 'api');
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

/**
 * Handle getting conversation history from AI service.
 *
 * Calls GET /chat/history/{user_id}?book_id=X&limit=N on the AI service.
 * The AI service returns turns from the chat_transcripts PostgreSQL table.
 */
function handleGetHistory($userId, $accessControl) {
    try {
        $conversationKey = $_GET['key'] ?? null;
        if (!$conversationKey) {
            throw new Exception('Conversation key is required');
        }

        $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;

        // Parse conversation key to determine type and entity ID
        $bookId = null;
        $writingId = null;

        if (preg_match('/^book_(\d+)$/', $conversationKey, $matches)) {
            $bookId = intval($matches[1]);

            // Check permissions
            if (!$accessControl->canAccessBook($userId, $bookId)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Access denied to this book']);
                exit;
            }
        } elseif (preg_match('/^writing_(\d+)$/', $conversationKey, $matches)) {
            $writingId = intval($matches[1]);

            if (!$accessControl->canAccessWritingProject($userId, $writingId)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'error' => 'Access denied to this writing project']);
                exit;
            }
        }
        // 'general' and other keys pass through without entity-level checks

        // Construct session_id same way as send_message
        $sessionIdForHistory = null;
        if ($bookId) {
            $sessionIdForHistory = 'legacy_' . $userId . '_' . $bookId;
            // Try to find the most recent Journey 2 session for this book (any status)
            try {
                $db = getDbConnection();
                $sessStmt = $db->prepare("
                    SELECT id FROM journey2_sessions
                    WHERE user_id = ? AND book_id = ?
                    ORDER BY created_at DESC LIMIT 1
                ");
                $sessStmt->execute([$userId, $bookId]);
                $sessRow = $sessStmt->fetch(PDO::FETCH_ASSOC);
                if ($sessRow) {
                    $sessionIdForHistory = $sessRow['id'];
                }
            } catch (PDOException $e) {
                // Use legacy fallback
            }
        }

        // Call AI service history endpoint
        // Always pass both session_id AND book_id so Python can try session_id first, fall back to metadata
        try {
            $queryParams = ['limit' => $limit];
            if ($sessionIdForHistory) {
                $queryParams['session_id'] = $sessionIdForHistory;
            }
            if ($bookId) {
                $queryParams['book_id'] = $bookId;
            }

            $response = callAiService('GET', '/chat/history/' . $userId, $queryParams);

            // AI service returns: { user_id, turns: [...], total_count }
            // Each turn has: session_id, user_id, turn_number, role, content, tool_calls, metadata, created_at
            $turns = $response['turns'] ?? [];
            $messages = [];

            foreach ($turns as $turn) {
                $role = $turn['role'] ?? 'unknown';
                $content = $turn['content'] ?? '';
                $timestamp = $turn['created_at'] ?? null;

                // Normalize roles to frontend format
                if ($role === 'user') {
                    $role = 'human';
                } elseif ($role === 'assistant') {
                    $role = 'ai';
                }

                // Convert markdown to HTML for AI responses
                if ($role === 'ai' && !empty($content)) {
                    $content = markdownToHtml($content);
                }

                $messages[] = [
                    'role' => $role,
                    'content' => $content,
                    'timestamp' => $timestamp,
                ];
            }

            // Reverse so oldest first (AI service returns DESC order)
            $messages = array_reverse($messages);

            echo json_encode([
                'success' => true,
                'data' => [
                    'messages' => $messages,
                    'conversation_key' => $conversationKey,
                ]
            ]);

        } catch (Exception $e) {
            $code = $e->getCode();

            // 404 = no history yet, return empty
            if ($code === 404) {
                echo json_encode([
                    'success' => true,
                    'data' => [
                        'messages' => [],
                        'conversation_key' => $conversationKey,
                    ]
                ]);
                exit;
            }

            flog(LEVEL_ERROR, "Chat history retrieval failed: " . $e->getMessage(), 'api');
            throw new Exception('Unable to load conversation history. Please try again.');
        }

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Failed to retrieve conversation history: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

/**
 * Handle sending a chat message via the Journey 2 AI service.
 */
function handleSendMessage($userId, $accessControl, $start_time) {
    try {
        // Get JSON input
        $input = json_decode(file_get_contents('php://input'), true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON input');
        }

        // Apply rate limiting for chat
        $accessControl->checkRateLimit($userId, 'chat_message', 50); // 50 messages per hour

        // Validate required parameters
        if (empty($input['message'])) {
            throw new Exception('Message parameter is required');
        }

        $message = trim($input['message']);
        if (strlen($message) < 1 || strlen($message) > 2000) {
            throw new Exception('Message must be between 1 and 2000 characters');
        }

        // Parse conversation parameters
        $conversationType = $input['conversation_type'] ?? 'general';
        $context = $input['context'] ?? [];
        $conversationKey = $input['conversation_key'] ?? null;

        // Extract entity info from conversation_key if provided
        $entityType = null;
        $entityId = null;
        if ($conversationKey && preg_match('/^([a-z_]+)_(\d+)$/', $conversationKey, $matches)) {
            $entityType = $matches[1];
            $entityId = (int)$matches[2];
        }

        // Use context if provided, otherwise use extracted values
        $bookId = $context['entity_id'] ?? $entityId;

        // Auto-populate context for book conversations
        if ($conversationType === 'book' || $entityType === 'book') {
            if (!$bookId && $conversationKey) {
                if (preg_match('/book_(\d+)/', $conversationKey, $matches)) {
                    $bookId = (int)$matches[1];
                    $context['entity_type'] = 'book';
                    $context['entity_id'] = $bookId;
                }
            } elseif ($bookId) {
                $context['entity_type'] = 'book';
                $context['entity_id'] = $bookId;
            }

            if (!$bookId) {
                throw new Exception('Book ID is required for book conversations');
            }
        } elseif ($conversationType === 'writing' || $entityType === 'writing') {
            $writingId = $context['entity_id'] ?? $entityId;

            if (!$writingId && $conversationKey) {
                if (preg_match('/writing_(\d+)/', $conversationKey, $matches)) {
                    $writingId = (int)$matches[1];
                    $context['entity_type'] = 'writing';
                    $context['entity_id'] = $writingId;
                }
            } elseif ($writingId) {
                $context['entity_type'] = 'writing';
                $context['entity_id'] = $writingId;
            }

            if (!$writingId) {
                throw new Exception('Writing ID is required for writing conversations');
            }
        }

        // Check access permissions for resource-specific conversations
        if (!empty($context['entity_type']) && !empty($context['entity_id'])) {
            if ($context['entity_type'] === 'book') {
                if (!$accessControl->canAccessBook($userId, $context['entity_id'])) {
                    throw new Exception('Access denied to this book');
                }
            } elseif ($context['entity_type'] === 'writing') {
                if (!$accessControl->canAccessWritingProject($userId, $context['entity_id'])) {
                    throw new Exception('Access denied to this writing project');
                }
            }
        }

        // Auto-generate conversation key if not provided
        if (!$conversationKey) {
            if (!empty($context['entity_type']) && !empty($context['entity_id'])) {
                $conversationKey = $context['entity_type'] . '_' . $context['entity_id'];
            } else {
                $conversationKey = 'general';
            }
        }

        // Debug logging
        if (!empty($context['entity_type']) && !empty($context['entity_id'])) {
            flog(LEVEL_DEBUG, "Creating chat request - Type: {$context['entity_type']}, ID: {$context['entity_id']}, User: {$userId}", 'api');
        }

        $responseContent = null;
        $toolsUsed = [];
        $routing = null;

        // Route to appropriate handler based on conversation type
        if ($conversationType === 'book' && !empty($context['entity_id'])) {
            $bookResponse = sendBookChatMessage($userId, $context['entity_id'], $message, $conversationKey, $context);
            $responseContent = $bookResponse['response'];
            $toolsUsed = $bookResponse['tools_used'] ?? [];
            $routing = $bookResponse['routing'] ?? null;
        } elseif ($conversationType === 'writing' && !empty($context['entity_id'])) {
            // Writing chat: not yet supported in Journey 2, return placeholder
            $responseContent = markdownToHtml("Writing project chat is being migrated to the new system. Please check back soon.");
        } elseif ($conversationType === 'general') {
            // General chat: not yet supported in Journey 2, return placeholder
            $responseContent = markdownToHtml("General chat is being migrated to the new system. Please check back soon.");
        } else {
            $responseContent = "I'm sorry, but this conversation type is not yet supported. Please try chatting about a specific book or writing project.";
        }

        // Record response time
        $response_time = round((microtime(true) - $start_time) * 1000, 2);

        // Build response - map Journey 2 response to legacy frontend format
        $responseData = [
            'success' => true,
            'data' => [
                'response' => $responseContent,
                'conversation_key' => $conversationKey,
                'highlightCheckpoints' => [],    // Journey 2 handles highlights differently
                'scene_checkpoints' => [],       // Legacy field, kept for frontend compat
                'scene_completed' => false,       // Journey 2 uses sessions
                'new_objective' => null,          // Generated separately in Journey 2
                'tools_used' => $toolsUsed,
                'routing' => $routing,
                'usage' => [
                    'response_time_ms' => $response_time,
                ],
            ]
        ];

        // Log successful API call
        flog(LEVEL_INFO, "Chat message processed - User: {$userId}, Type: {$conversationType}, Response time: {$response_time}ms", 'api');

        // Log chat events to user_events
        $chatBookId = $context['entity_id'] ?? null;
        logUserEvent($userId, 'chat_message', [
            'role' => 'user',
            'message' => $message,
            'conversation_key' => $conversationKey,
        ], null, $chatBookId ? (int)$chatBookId : null);

        logUserEvent($userId, 'chat_message', [
            'role' => 'assistant',
            'message' => strip_tags($responseContent),
            'conversation_key' => $conversationKey,
            'tools_used' => $toolsUsed,
        ], null, $chatBookId ? (int)$chatBookId : null);

        echo json_encode($responseData);

    } catch (Exception $e) {
        $response_time = round((microtime(true) - $start_time) * 1000, 2);

        flog(LEVEL_ERROR, "Chat API error - User: {$userId}, Error: " . $e->getMessage() . ", Response time: {$response_time}ms", 'api');

        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
        ]);
    }
    exit;
}

/**
 * Send a chat message to the Journey 2 AI service for book conversations.
 *
 * Uses DSPyClient->chat() which calls POST /chat on the AI service.
 * Builds the full ChatRequest with book metadata, chapter info, etc.
 */
function sendBookChatMessage($userId, $bookId, $message, $conversationKey, $context) {
    try {
        $db = getDbConnection();
        $dspyClient = new DSPyClient();

        // Fetch book details (title, author required by ChatRequest)
        $bookStmt = $db->prepare('SELECT id, title, author FROM books WHERE id = ?');
        $bookStmt->execute([$bookId]);
        $book = $bookStmt->fetch(PDO::FETCH_ASSOC);

        if (!$book) {
            return [
                'response' => "Book not found. Please try selecting a different book.",
                'tools_used' => [],
                'routing' => null,
            ];
        }

        // Determine current chapter
        $chapterNumber = null;
        $chapterTitle = null;

        // Prefer frontend-provided chapter_number
        $frontendChapter = $context['chapter_number'] ?? null;
        if ($frontendChapter) {
            $chapterNumber = (int)$frontendChapter;

            // Try to get chapter title
            $chStmt = $db->prepare('SELECT title FROM book_chapters WHERE book_id = ? AND chapter_number = ?');
            $chStmt->execute([$bookId, $chapterNumber]);
            $ch = $chStmt->fetch(PDO::FETCH_ASSOC);
            if ($ch) {
                $chapterTitle = $ch['title'];
            }
        } else {
            // Fallback: Get the most recent chapter the user was reading
            $stmt = $db->prepare("
                SELECT chapter_number, progress_percentage
                FROM user_chapter_progress
                WHERE user_id = ? AND book_id = ?
                AND progress_percentage > 0
                ORDER BY last_read_at DESC, chapter_number DESC
                LIMIT 1
            ");
            $stmt->execute([$userId, $bookId]);
            $currentProgress = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($currentProgress) {
                $chapterNumber = intval($currentProgress['chapter_number']);

                // Get chapter title
                $chStmt = $db->prepare('SELECT title FROM book_chapters WHERE book_id = ? AND chapter_number = ?');
                $chStmt->execute([$bookId, $chapterNumber]);
                $ch = $chStmt->fetch(PDO::FETCH_ASSOC);
                if ($ch) {
                    $chapterTitle = $ch['title'];
                }
            }
        }

        // Get user sketch if available (from journey2_sessions)
        $userSketch = null;
        try {
            $sketchStmt = $db->prepare("
                SELECT user_sketch FROM journey2_sessions
                WHERE user_id = ? AND book_id = ? AND status = 'active'
                ORDER BY created_at DESC LIMIT 1
            ");
            $sketchStmt->execute([$userId, $bookId]);
            $sketchRow = $sketchStmt->fetch(PDO::FETCH_ASSOC);
            if ($sketchRow && !empty($sketchRow['user_sketch'])) {
                $userSketch = json_decode($sketchRow['user_sketch'], true);
            }
        } catch (PDOException $e) {
            // Table may not exist - sketch is optional
        }

        // Get active session ID for this book
        $sessionId = 'legacy_' . $userId . '_' . $bookId;
        try {
            $sessStmt = $db->prepare("
                SELECT session_id FROM journey2_sessions
                WHERE user_id = ? AND book_id = ? AND status = 'active'
                ORDER BY created_at DESC LIMIT 1
            ");
            $sessStmt->execute([$userId, $bookId]);
            $sessRow = $sessStmt->fetch(PDO::FETCH_ASSOC);
            if ($sessRow) {
                $sessionId = $sessRow['session_id'];
            }
        } catch (PDOException $e) {
            // Table may not exist - use fallback session ID
        }

        // Get objectives if available
        $objectives = [];
        try {
            $objStmt = $db->prepare('SELECT objective FROM journey2_objectives WHERE session_id = ? AND status = "active"');
            $objStmt->execute([$sessionId]);
            while ($obj = $objStmt->fetch(PDO::FETCH_ASSOC)) {
                $objectives[] = $obj['objective'];
            }
        } catch (PDOException $e) {
            // Table may not exist - objectives are optional
        }

        // Prepend highlighted text context if provided
        $messageWithContext = $message;
        $highlightedText = $context['highlighted_text'] ?? null;
        if ($highlightedText) {
            $messageWithContext = "[The user highlighted the following passage and is asking about it: \"{$highlightedText}\"]\n\n{$message}";
        }

        // Build Journey 2 ChatRequest
        $chatRequest = [
            'query' => $messageWithContext,
            'user_id' => (string)$userId,
            'session_id' => $sessionId,
            'book_id' => (int)$bookId,
            'book_title' => $book['title'],
            'book_author' => $book['author'],
            'chapter_number' => $chapterNumber,
            'chapter_title' => $chapterTitle,
            'user_sketch' => $userSketch,
            'objectives' => $objectives,
            'conversation_history' => $context['conversation_history'] ?? [],
        ];

        flog(LEVEL_DEBUG, "Sending chat request to AI service - User: {$userId}, Book: {$bookId}, Session: {$sessionId}", 'api');

        // Call AI service via DSPyClient
        $response = $dspyClient->chat($chatRequest);

        // Extract response fields
        $responseContent = $response['message'] ?? '';

        // Convert markdown to HTML
        if (!empty($responseContent)) {
            $responseContent = markdownToHtml($responseContent);
        }

        return [
            'response' => $responseContent,
            'tools_used' => $response['tools_used'] ?? [],
            'routing' => $response['routing'] ?? null,
        ];

    } catch (Exception $e) {
        $errorMessage = $e->getMessage();
        $errorCode = $e->getCode();

        flog(LEVEL_ERROR, "AI service chat error for book {$bookId} - Code: {$errorCode}, Message: {$errorMessage}", 'api');

        // Check if error indicates missing embeddings or service unavailable
        if ($errorCode === 404 || strpos($errorMessage, 'embeddings') !== false || strpos($errorMessage, 'not found') !== false) {
            return [
                'response' => "This book is still being processed for chat. Embeddings are being generated in the background. Please try again in a few minutes.",
                'tools_used' => [],
                'routing' => null,
            ];
        }

        if ($errorCode === 502 || $errorCode === 503) {
            return [
                'response' => "I'm having trouble connecting to the chat system right now. Please try again in a moment.",
                'tools_used' => [],
                'routing' => null,
            ];
        }

        return [
            'response' => "I encountered an error while processing your message. Please try again.",
            'tools_used' => [],
            'routing' => null,
        ];
    }
}

/**
 * Get user's reading progress for a book to provide context to AI service.
 */
function getUserBookReadingProgress($userId, $bookId) {
    try {
        $db = getDbConnection();

        $stmt = $db->prepare("
            SELECT
                chapter_number,
                words_read,
                progress_percentage,
                is_completed,
                reading_time_minutes,
                first_read_at,
                last_read_at
            FROM user_chapter_progress
            WHERE user_id = ? AND book_id = ?
            ORDER BY chapter_number ASC
        ");
        $stmt->execute([$userId, $bookId]);
        $chapterProgress = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$chapterProgress || count($chapterProgress) === 0) {
            return [];
        }

        $formattedProgress = [];
        foreach ($chapterProgress as $chapter) {
            $formattedProgress[] = [
                'chapterNumber' => intval($chapter['chapter_number']),
                'wordsRead' => intval($chapter['words_read'] ?? 0),
                'progressPercentage' => floatval($chapter['progress_percentage'] ?? 0),
                'isCompleted' => (bool)$chapter['is_completed'],
                'readingTimeMinutes' => intval($chapter['reading_time_minutes'] ?? 0),
                'firstReadAt' => $chapter['first_read_at'],
                'lastReadAt' => $chapter['last_read_at'],
            ];
        }

        return $formattedProgress;
    } catch (Exception $e) {
        flog(LEVEL_WARNING, "Failed to get user reading progress: " . $e->getMessage(), 'api');
        return [];
    }
}

/**
 * Handle deleting book chat history via AI service.
 *
 * Finds the active session for the user+book, then calls
 * DELETE /chat/history/{user_id}/{session_id} on the AI service.
 */
function handleDeleteBookChatHistory($userId, $accessControl) {
    try {
        $bookId = isset($_GET['book_id']) ? intval($_GET['book_id']) : null;

        if (!$bookId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Book ID is required']);
            exit;
        }

        // Check permissions
        if (!$accessControl->canAccessBook($userId, $bookId)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied to this book']);
            exit;
        }

        // Find the session ID for this user+book to delete its transcript
        $db = getDbConnection();
        $sessionId = null;

        try {
            $sessStmt = $db->prepare("
                SELECT session_id FROM journey2_sessions
                WHERE user_id = ? AND book_id = ?
                ORDER BY created_at DESC LIMIT 1
            ");
            $sessStmt->execute([$userId, $bookId]);
            $sessRow = $sessStmt->fetch(PDO::FETCH_ASSOC);
            if ($sessRow) {
                $sessionId = $sessRow['session_id'];
            }
        } catch (PDOException $e) {
            // Table may not exist
        }

        // Fallback session ID format (matches sendBookChatMessage)
        if (!$sessionId) {
            $sessionId = 'legacy_' . $userId . '_' . $bookId;
        }

        try {
            $response = callAiService('DELETE', '/chat/history/' . $userId . '/' . $sessionId);

            flog(LEVEL_INFO, "Book chat history deleted - User: {$userId}, Book: {$bookId}, Session: {$sessionId}", 'api');

            echo json_encode([
                'success' => true,
                'message' => 'Chat history deleted successfully',
            ]);
        } catch (Exception $e) {
            $code = $e->getCode();

            // 404 = no history to delete - treat as success
            if ($code === 404) {
                echo json_encode([
                    'success' => true,
                    'message' => 'No chat history found to delete',
                ]);
                exit;
            }

            throw $e;
        }

    } catch (Exception $e) {
        flog(LEVEL_ERROR, "Failed to delete book chat history: " . $e->getMessage(), 'api');
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to delete chat history']);
    }
    exit;
}
