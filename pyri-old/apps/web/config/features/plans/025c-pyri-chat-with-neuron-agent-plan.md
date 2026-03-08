# Implementation Plan: Pyri Chat with NeuronAI Agent

## Overview

Refactor the Pyri chat system to use NeuronAI Agent classes instead of custom chat implementations, completing Step 11 of the 025-vector-database-book-parser plan and fixing conversational context issues.

## Current State Analysis

### Existing Chat Implementation Issues
1. **`api/_chat.php`**: 1070+ lines of custom chat logic with manual message construction
2. **`DatabaseChatHistory.php`**: Incorrectly trying to use `rag_conversation_history` table with wrong schema
3. **Context Loss**: "yes" responses interpreted as spoiler permissions instead of conversation continuity
4. **Multiple Endpoints**: `_chat.php`, `_chat_simple.php`, `_chat_conversation.php` with duplicate logic

### Current Database Schema Problems
- `rag_conversation_history` table designed for RAG storage, not conversation messages
- Missing proper conversation and message tables for NeuronAI integration
- Base64 encoded content in wrong columns causing retrieval issues

## NeuronAI Research Findings

Based on thorough analysis of NeuronAI framework documentation and local implementation:

### Core Architecture Patterns ✅ CONFIRMED

1. **AbstractChatHistory Implementation Pattern**:
   - Must implement `storeMessage()`, `removeOldestMessage()`, and `clear()` abstract methods
   - Automatic context window management via `cutHistoryToContextWindow()` (default 50,000 tokens)
   - Token usage tracking with marginal consumption calculation
   - Built-in serialization/unserialization for message persistence using `jsonSerialize()`
   - Message history stored in `$this->history` array

2. **Agent Extension Pattern**:
   - Extend `NeuronAI\Agent` class with proper provider setup
   - Override `provider()` method for AI provider configuration (OpenAI, Anthropic, etc.)
   - Use `setInstructions()` method for dynamic system prompts
   - Leverage `ResolveChatHistory` trait via `withChatHistory()` method
   - Access chat history via `resolveChatHistory()` method

3. **Message System**:
   - Use `Message`, `UserMessage`, `AssistantMessage` classes from `NeuronAI\Chat\Messages`
   - Support metadata via `addMetadata()`, usage tracking with `Usage` class
   - Proper role-based message handling with `Message::ROLE_*` constants
   - Automatic token calculation and context window enforcement

### Key Implementation Insights ✅ VALIDATED

1. **Chat History Management**:
   - Context window automatically enforced when adding messages
   - Messages automatically removed via `removeOldestMessage()` when context limit exceeded
   - Built-in usage calculation with `calculateTotalUsage()` method
   - Support for encrypted content in custom database implementations
   - FileChatHistory example shows JSON persistence pattern

2. **Agent Setup Best Practices**:
   - Use `withChatHistory()` to inject custom chat history or override `chatHistory()` method
   - System instructions via `setInstructions()` for dynamic prompts
   - Provider configuration through `setProvider()` or override `provider()` method
   - Event system available for monitoring chat interactions (optional)

3. **Database Integration Pattern**:
   - Custom chat history classes extend `AbstractChatHistory`
   - JSON serialization/unserialization built into base class
   - `storeMessage()` called automatically when messages added
   - Context window management handled by framework

### Architecture Validation ✅ CONFIRMED

Our planned implementation aligns perfectly with NeuronAI patterns:
- **DatabaseChatHistory** extending AbstractChatHistory ✓
- **PyriChatAgent** extending Agent with book context ✓  
- **Conversation tables** for proper NeuronAI message storage ✓
- **Unified chat API** using agent-based approach ✓

## Implementation Steps

### Step 1: Create Conversation Database Schema (2 hours)

#### 1.1 Create Migration
```bash
vendor/bin/phinx create AddConversationTables
```

#### 1.2 Migration Content
```php
<?php
use Phinx\Migration\AbstractMigration;

class AddConversationTables extends AbstractMigration
{
    public function up()
    {
        // Conversations table
        $this->table('conversations')
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('conversation_key', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('conversation_type', 'enum', [
                'values' => ['book', 'writing', 'knowledge_graph', 'general'],
                'null' => false
            ])
            ->addColumn('context_entity_type', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('context_entity_id', 'integer', ['null' => true])
            ->addColumn('context_metadata', 'json', ['null' => true])
            ->addColumn('total_messages', 'integer', ['default' => 0])
            ->addColumn('total_tokens', 'integer', ['default' => 0])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['user_id'])
            ->addIndex(['conversation_type'])
            ->addIndex(['conversation_key'], ['unique' => true])
            ->create();

        // Conversation Messages table
        $this->table('conversation_messages')
            ->addColumn('conversation_id', 'integer', ['null' => false])
            ->addColumn('role', 'enum', [
                'values' => ['system', 'user', 'assistant', 'tool'],
                'null' => false
            ])
            ->addColumn('content', 'text', ['null' => false, 'comment' => 'Encrypted message content'])
            ->addColumn('metadata', 'json', ['null' => true])
            ->addColumn('token_count', 'integer', ['default' => 0])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addForeignKey('conversation_id', 'conversations', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['conversation_id'])
            ->addIndex(['role'])
            ->addIndex(['created_at'])
            ->create();
    }

    public function down()
    {
        $this->table('conversation_messages')->drop()->save();
        $this->table('conversations')->drop()->save();
    }
}
```

#### 1.3 Run Migration
```bash
vendor/bin/phinx migrate
```

### Step 2: Implement DatabaseChatHistory Class (2 hours)

#### 2.1 Fix DatabaseChatHistory to Extend NeuronAI AbstractChatHistory

Based on NeuronAI research findings, update existing DatabaseChatHistory class to properly extend AbstractChatHistory:

**Required NeuronAI Classes & Methods:**
- `use NeuronAI\Chat\History\AbstractChatHistory;`
- `use NeuronAI\Chat\Messages\Message;`
- `use NeuronAI\Chat\Messages\Usage;`
- Implement: `storeMessage(Message $message): AbstractChatHistory`
- Implement: `removeOldestMessage(): AbstractChatHistory`  
- Implement: `clear(): AbstractChatHistory`
- Use: `$this->history` array (inherited from AbstractChatHistory)
- Use: `$this->contextWindow` property (inherited, default 50000)
- Use: `calculateTotalUsage(): int` method (inherited)
- Use: `jsonSerialize()` and `unserializeMessage()` methods (inherited)
```php
<?php
// components/ai/DatabaseChatHistory.php

namespace PyriAI;

use NeuronAI\Chat\History\AbstractChatHistory;
use NeuronAI\Chat\Messages\Message;
use Exception;

class DatabaseChatHistory extends AbstractChatHistory
{
    private int $userId;
    private string $conversationKey;
    private string $conversationType;
    private ?string $contextEntityType;
    private ?int $contextEntityId;
    private array $contextMetadata;
    private int $conversationId;

    public function __construct(
        int $userId,
        string $conversationKey,
        string $conversationType = 'general',
        ?string $contextEntityType = null,
        ?int $contextEntityId = null,
        array $contextMetadata = [],
        int $contextWindow = 50000
    ) {
        parent::__construct($contextWindow);
        
        $this->userId = $userId;
        $this->conversationKey = $conversationKey;
        $this->conversationType = $conversationType;
        $this->contextEntityType = $contextEntityType;
        $this->contextEntityId = $contextEntityId;
        $this->contextMetadata = $contextMetadata;
        
        $this->initializeConversation();
        $this->loadExistingMessages();
    }

    private function initializeConversation(): void
    {
        require_once __DIR__ . '/../shared/db.inc.php';
        
        // Find or create conversation
        $conversation = sqlSelect1(
            "SELECT id FROM conversations WHERE conversation_key = ?",
            's',
            [$this->conversationKey]
        );
        
        if ($conversation) {
            $this->conversationId = (int)$conversation['id'];
        } else {
            // Create new conversation
            sqlQuery(
                "INSERT INTO conversations (user_id, conversation_key, conversation_type, context_entity_type, context_entity_id, context_metadata) VALUES (?, ?, ?, ?, ?, ?)",
                'isssss',
                [
                    $this->userId,
                    $this->conversationKey,
                    $this->conversationType,
                    $this->contextEntityType,
                    $this->contextEntityId,
                    json_encode($this->contextMetadata)
                ]
            );
            
            $this->conversationId = sqlInsertId();
        }
    }

    private function loadExistingMessages(): void
    {
        require_once __DIR__ . '/../shared/db.inc.php';
        
        $messages = sqlSelectAll(
            "SELECT role, content, metadata, token_count FROM conversation_messages WHERE conversation_id = ? ORDER BY created_at ASC",
            'i',
            [$this->conversationId]
        );
        
        foreach ($messages as $msgData) {
            $content = $this->decryptContent($msgData['content']);
            $metadata = json_decode($msgData['metadata'] ?? '{}', true);
            
            $message = new Message($msgData['role'], $content);
            if (!empty($metadata)) {
                foreach ($metadata as $key => $value) {
                    $message->addMetadata($key, $value);
                }
            }
            
            // Add to internal history without triggering storage
            $this->history[] = $message;
        }
    }

    protected function storeMessage(Message $message): AbstractChatHistory
    {
        require_once __DIR__ . '/../shared/db.inc.php';
        
        try {
            $encryptedContent = $this->encryptContent($message->getContent());
            $metadata = json_encode($message->getMetadata());
            $tokenCount = $message->getUsage() ? $message->getUsage()->getTotal() : 0;
            
            sqlQuery(
                "INSERT INTO conversation_messages (conversation_id, role, content, metadata, token_count) VALUES (?, ?, ?, ?, ?)",
                'isssi',
                [
                    $this->conversationId,
                    $message->getRole(),
                    $encryptedContent,
                    $metadata,
                    $tokenCount
                ]
            );
            
            // Update conversation stats
            sqlQuery(
                "UPDATE conversations SET total_messages = total_messages + 1, total_tokens = total_tokens + ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                'ii',
                [$tokenCount, $this->conversationId]
            );
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error storing message: " . $e->getMessage());
        }
        
        return $this;
    }

    public function removeOldestMessage(): AbstractChatHistory
    {
        if (empty($this->history)) {
            return $this;
        }
        
        require_once __DIR__ . '/../shared/db.inc.php';
        
        try {
            // Remove from database (oldest message)
            sqlQuery(
                "DELETE FROM conversation_messages WHERE conversation_id = ? ORDER BY created_at ASC LIMIT 1",
                'i',
                [$this->conversationId]
            );
            
            // Update conversation stats
            sqlQuery(
                "UPDATE conversations SET total_messages = total_messages - 1, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                'i',
                [$this->conversationId]
            );
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error removing oldest message: " . $e->getMessage());
        }
        
        return $this;
    }

    public function clear(): AbstractChatHistory
    {
        require_once __DIR__ . '/../shared/db.inc.php';
        
        try {
            sqlQuery(
                "DELETE FROM conversation_messages WHERE conversation_id = ?",
                'i',
                [$this->conversationId]
            );
            
            sqlQuery(
                "UPDATE conversations SET total_messages = 0, total_tokens = 0, updated_at = CURRENT_TIMESTAMP WHERE id = ?",
                'i',
                [$this->conversationId]
            );
            
            $this->history = [];
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error clearing conversation: " . $e->getMessage());
        }
        
        return $this;
    }

    public function getConversationContext(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'user_id' => $this->userId,
            'conversation_key' => $this->conversationKey,
            'conversation_type' => $this->conversationType,
            'context_entity_type' => $this->contextEntityType,
            'context_entity_id' => $this->contextEntityId,
            'context_metadata' => $this->contextMetadata,
            'message_count' => count($this->history),
            'total_usage' => $this->calculateTotalUsage()
        ];
    }

    public function getRecentMessages(int $limit = 5): array
    {
        $recentMessages = array_slice($this->history, -$limit);
        
        return array_map(function (Message $message) {
            return [
                'role' => $message->getRole(),
                'content' => $message->getContent(),
                'timestamp' => time(), // Could be improved with actual timestamp
                'metadata' => $message->getMetadata()
            ];
        }, $recentMessages);
    }

    private function encryptContent(string $content): string
    {
        // Use existing encryption from config if available
        $key = getenv('VECTOR_ENCRYPTION_KEY') ?: hash('sha256', 'default_key_' . $this->userId);
        $iv = openssl_random_pseudo_bytes(16);
        $encrypted = openssl_encrypt($content, 'AES-256-GCM', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $encrypted);
    }

    private function decryptContent(string $encryptedContent): string
    {
        $key = getenv('VECTOR_ENCRYPTION_KEY') ?: hash('sha256', 'default_key_' . $this->userId);
        $data = base64_decode($encryptedContent);
        $iv = substr($data, 0, 16);
        $tag = substr($data, 16, 16);
        $encrypted = substr($data, 32);
        
        return openssl_decrypt($encrypted, 'AES-256-GCM', $key, OPENSSL_RAW_DATA, $iv, $tag);
    }
}
```

### Step 3: Create PyriChatAgent Class (3 hours)

#### 3.1 Create PyriChatAgent

**Required NeuronAI Classes & Methods:**
- `use NeuronAI\Agent;`
- `use NeuronAI\Chat\Messages\UserMessage;`
- `use NeuronAI\Chat\Messages\Message;`
- `use NeuronAI\Providers\OpenAI\OpenAI;`
- Extend: `Agent` class
- Override: `provider(): AIProviderInterface` method
- Use: `setInstructions(string $instructions): AgentInterface`
- Use: `withChatHistory(AbstractChatHistory $chatHistory): self`
- Use: `chat(Message|array $messages): Message` method
- Use: `resolveChatHistory(): AbstractChatHistory` method
```php
<?php
// components/ai/PyriChatAgent.php

namespace PyriAI;

use NeuronAI\Agent;
use NeuronAI\Chat\Messages\UserMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Providers\OpenAI\OpenAI;
use PyriAI\DatabaseChatHistory;

class PyriChatAgent extends Agent
{
    private int $userId;
    private ?int $bookId = null;
    private bool $allowSpoilers = false;
    private string $conversationType;
    private ?string $contextEntityType = null;
    private ?int $contextEntityId = null;
    private array $contextMetadata = [];

    public function __construct(
        int $userId,
        string $conversationType = 'general',
        ?string $contextEntityType = null,
        ?int $contextEntityId = null,
        array $contextMetadata = []
    ) {
        $this->userId = $userId;
        $this->conversationType = $conversationType;
        $this->contextEntityType = $contextEntityType;
        $this->contextEntityId = $contextEntityId;
        $this->contextMetadata = $contextMetadata;
        
        // CRITICAL: Initialize with OpenAI provider using NeuronAI pattern
        $this->setProvider($this->provider());
        $this->setInstructions($this->buildSystemPrompt());
        
        // Set up conversation-specific chat history using NeuronAI pattern
        $conversationKey = $this->generateConversationKey();
        $chatHistory = new DatabaseChatHistory(
            $userId,
            $conversationKey,
            $conversationType,
            $contextEntityType,
            $contextEntityId,
            $contextMetadata
        );
        
        // Use NeuronAI's withChatHistory method instead of setChatHistory
        $this->withChatHistory($chatHistory);
    }

    public function setBookContext(int $bookId): self
    {
        $this->bookId = $bookId;
        $this->contextEntityType = 'book';
        $this->contextEntityId = $bookId;
        $this->setInstructions($this->buildSystemPrompt());
        return $this;
    }

    public function setSpoilerPolicy(bool $allowSpoilers = false): self
    {
        $this->allowSpoilers = $allowSpoilers;
        $this->setInstructions($this->buildSystemPrompt());
        return $this;
    }

    // CRITICAL: Override provider method as required by NeuronAI Agent pattern
    protected function provider(): AIProviderInterface
    {
        $apiKey = NEURON_AI_API_KEY;
        $chatModel = NEURON_AI_CHAT_MODEL;
        return new OpenAI($apiKey, $chatModel);
    }

    public function chatWithRAG(string $message): Message
    {
        // Get RAG context if we have book context
        $ragContext = null;
        if ($this->bookId) {
            $ragContext = $this->retrieveRAGContext($message);
        }
        
        // Add RAG context to system prompt if available
        if ($ragContext) {
            $contextualPrompt = $this->instructions() . "\n\nRelevant context:\n" . $ragContext;
            $this->setInstructions($contextualPrompt);
        }
        
        // Use NeuronAI parent chat method with proper Message object
        $userMessage = new UserMessage($message);
        return $this->chat($userMessage);
    }

    private function buildSystemPrompt(): string
    {
        $prompt = "You are Pyri Assistant, an AI companion specialized in helping users analyze and understand their reading materials.";
        
        // Add spoiler handling based on current policy
        if ($this->allowSpoilers) {
            $prompt .= "\n\n**SPOILER MODE ACTIVE**: You have permission to provide detailed information including plot outcomes, character fates, and story conclusions. Answer questions directly with specific details.";
        } else {
            $prompt .= "\n\n**SPOILER PROTECTION**: If your response would reveal plot outcomes, character fates, or story endings that would diminish the reading experience, format your response as: [Warning explaining the spoiler risk][SPOILER_WARNING][Your full answer].";
        }
        
        // Add book context if available
        if ($this->bookId) {
            $bookStats = $this->getBookStatistics($this->bookId);
            if ($bookStats) {
                $prompt .= "\n\nBook Information:\n";
                $prompt .= "- Title: {$bookStats['title']}\n";
                $prompt .= "- Author: {$bookStats['author']}\n";
                
                if ($bookStats['progress_percentage'] > 0) {
                    $prompt .= "- User's Progress: {$bookStats['progress_percentage']}%\n";
                    $prompt .= "- Chapters Completed: {$bookStats['chapters_completed']} of {$bookStats['total_chapters']}\n";
                    $prompt .= "\n**CRITICAL**: Content from completed chapters is NOT a spoiler. Only content from future unread chapters should be treated as spoilers.";
                }
            }
        }
        
        // Add conversation continuity instructions
        $prompt .= "\n\n**CONVERSATION CONTINUITY**: When you offer further analysis or ask if the user wants more information, and they respond with 'yes' or similar affirmative responses, continue with the analysis you offered. Do not interpret simple affirmative responses as spoiler permissions unless they explicitly mention spoilers.";
        
        return $prompt;
    }

    private function generateConversationKey(): string
    {
        if ($this->contextEntityType && $this->contextEntityId) {
            return "{$this->conversationType}_{$this->contextEntityType}_{$this->contextEntityId}";
        }
        return "{$this->conversationType}_user_{$this->userId}";
    }

    private function retrieveRAGContext(string $message): ?string
    {
        if (!$this->bookId) {
            return null;
        }
        
        // Use existing RAG foundation
        require_once __DIR__ . '/RAGFoundation.php';
        $ragFoundation = new RAGFoundation();
        
        $ragOptions = [
            'max_chunks' => 5,
            'book_ids' => [$this->bookId],
            'context_strategy' => 'relevance_first'
        ];
        
        $ragContext = $ragFoundation->retrieveContext($message, $this->userId, $ragOptions);
        
        return $ragContext['full_context'] ?? null;
    }

    private function getBookStatistics(int $bookId): ?array
    {
        // Use existing function from _chat.php
        require_once __DIR__ . '/../../api/shared/db.inc.php';
        
        try {
            $bookQuery = "SELECT b.id, b.title, b.author, b.total_pages FROM books b WHERE b.id = ?";
            $book = sqlSelect1($bookQuery, 'i', [$bookId]);
            
            if (!$book) {
                return null;
            }
            
            $statsQuery = "SELECT COUNT(*) as total_chapters, SUM(word_count) as total_words FROM book_content WHERE book_id = ? AND content_type = 'chapter'";
            $stats = sqlSelect1($statsQuery, 'i', [$bookId]);
            
            $progressQuery = "SELECT progress_percentage, words_read, current_chapter_id FROM user_reading_progress WHERE user_id = ? AND book_id = ?";
            $progress = sqlSelect1($progressQuery, 'ii', [$this->userId, $bookId]);
            
            $chaptersCompleted = 0;
            if ($progress && $progress['words_read'] > 0) {
                $chaptersQuery = "SELECT COUNT(*) as completed_chapters FROM (SELECT chapter_number, SUM(word_count) OVER (ORDER BY chapter_number) as cumulative_words FROM book_content WHERE book_id = ? AND content_type = 'chapter') t WHERE ? >= cumulative_words * 0.8";
                $result = sqlSelect1($chaptersQuery, 'ii', [$bookId, $progress['words_read']]);
                $chaptersCompleted = $result ? (int)$result['completed_chapters'] : 0;
            }
            
            return [
                'title' => $book['title'],
                'author' => $book['author'],
                'total_pages' => (int)$book['total_pages'],
                'total_chapters' => (int)$stats['total_chapters'],
                'total_words' => (int)$stats['total_words'],
                'progress_percentage' => $progress ? (int)$progress['progress_percentage'] : 0,
                'words_read' => $progress ? (int)$progress['words_read'] : 0,
                'chapters_completed' => $chaptersCompleted
            ];
            
        } catch (Exception $e) {
            flog(LEVEL_ERROR, "Error getting book statistics: " . $e->getMessage());
            return null;
        }
    }
}
```

### Step 4: Refactor Chat Endpoints (2 hours)

#### 4.1 Create New Unified Chat API

**Required NeuronAI Classes & Methods:**
- `use NeuronAI\Chat\Messages\Message;` for response handling
- `use NeuronAI\Chat\Messages\Usage;` for token tracking
- Use: `$agent->chat(Message $message): Message` for conversations
- Use: `$response->getContent()` to get AI response text
- Use: `$response->getUsage()` for token consumption data
- Use: `$agent->resolveChatHistory()->getConversationContext()` for conversation metadata
```php
<?php
// api/chat.php

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../config/config.inc.php';
require_once __DIR__ . '/../components/ai/PyriChatAgent.php';
require_once __DIR__ . '/../components/auth/VectorAccessControl.php';

use PyriAI\PyriChatAgent;

$start_time = microtime(true);

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON input');
    }
    
    // Initialize access control and authenticate user
    $accessControl = new VectorAccessControl();
    $userIdentifier = $input['user_id'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? 1;
    $user = $accessControl->authenticateUser($userIdentifier);
    $userId = $user['id'];
    
    // Apply rate limiting
    $accessControl->checkRateLimit($userId, 'chat_message', 50);
    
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
    $options = $input['options'] ?? [];
    
    // Validate conversation type
    $validTypes = ['book', 'writing', 'knowledge_graph', 'general'];
    if (!in_array($conversationType, $validTypes)) {
        throw new Exception('Invalid conversation_type. Must be: ' . implode(', ', $validTypes));
    }
    
    // Validate entity access if specified
    if (!empty($context['entity_type']) && !empty($context['entity_id'])) {
        validateEntityAccess($accessControl, $userId, $context['entity_type'], $context['entity_id']);
    }
    
    // Create chat agent
    $agent = new PyriChatAgent(
        $userId,
        $conversationType,
        $context['entity_type'] ?? null,
        $context['entity_id'] ?? null,
        $context['metadata'] ?? []
    );
    
    // Set book context if specified
    if ($context['entity_type'] === 'book' && !empty($context['entity_id'])) {
        $agent->setBookContext($context['entity_id']);
    }
    
    // Check for spoiler permissions in conversation history
    $allowSpoilers = checkSpoilerPermissionInHistory($agent, $message);
    if ($allowSpoilers) {
        $agent->setSpoilerPolicy(true);
    }
    
    // Get AI response using agent
    $response = $agent->chatWithRAG($message);
    
    // Prepare response data
    $responseData = [
        'response' => $response->getContent(),
        'conversation_key' => $agent->resolveChatHistory()->getConversationContext()['conversation_key'],
        'conversation_type' => $conversationType,
        'usage' => null,
        'processing_time_ms' => round((microtime(true) - $start_time) * 1000, 2),
        'conversation' => $agent->resolveChatHistory()->getConversationContext()
    ];
    
    // Include usage information if available
    if ($response->getUsage()) {
        $responseData['usage'] = [
            'input_tokens' => $response->getUsage()->inputTokens,
            'output_tokens' => $response->getUsage()->outputTokens,
            'total_tokens' => $response->getUsage()->getTotal()
        ];
    }
    
    // Log chat interaction
    $accessControl->logSecurityEvent($userId, 'chat_message_processed', [
        'conversation_type' => $conversationType,
        'message_length' => strlen($message),
        'response_length' => strlen($response->getContent()),
        'tokens_used' => $response->getUsage() ? $response->getUsage()->getTotal() : 0
    ]);
    
    echo json_encode([
        'success' => true,
        'data' => $responseData
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    flog(LEVEL_ERROR, "Chat API Error: " . $e->getMessage());
    
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'execution_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
    ]);
}

function validateEntityAccess(VectorAccessControl $accessControl, int $userId, string $entityType, int $entityId): void
{
    switch ($entityType) {
        case 'book':
            $accessibleBooks = $accessControl->getAccessibleBooks($userId, [$entityId]);
            if (empty($accessibleBooks)) {
                throw new Exception('Access denied to specified book');
            }
            break;
        default:
            throw new Exception("Unknown entity type: {$entityType}");
    }
}

function checkSpoilerPermissionInHistory(PyriChatAgent $agent, string $currentMessage): bool
{
    // Get recent messages from agent's chat history
    $recentMessages = $agent->resolveChatHistory()->getRecentMessages(5);
    
    // Check current message for spoiler permission
    if (containsSpoilerPermission($currentMessage)) {
        return true;
    }
    
    // Check recent history for spoiler permission
    foreach ($recentMessages as $message) {
        if ($message['role'] === 'user' && containsSpoilerPermission($message['content'])) {
            return true;
        }
    }
    
    return false;
}

function containsSpoilerPermission(string $message): bool
{
    $message = strtolower(trim($message));
    
    // Explicit spoiler permission phrases
    $spoilerPhrases = [
        'yes, show spoilers',
        'show spoilers',
        'i want spoilers',
        'give me spoilers',
        'reveal spoilers',
        'spoilers are fine'
    ];
    
    // Don't treat simple "yes" as spoiler permission
    if ($message === 'yes') {
        return false;
    }
    
    foreach ($spoilerPhrases as $phrase) {
        if (strpos($message, $phrase) !== false) {
            return true;
        }
    }
    
    return false;
}
```

#### 4.2 Update Existing Endpoints
```php
// api/_chat.php
<?php
// Redirect to new unified endpoint
require_once __DIR__ . '/chat.php';

// api/_chat_simple.php  
<?php
// Redirect to new unified endpoint
require_once __DIR__ . '/chat.php';

// api/_chat_conversation.php
<?php
// Redirect to new unified endpoint
require_once __DIR__ . '/chat.php';
```

### Step 5: Testing & Validation (2 hours)

#### 5.1 Unit Tests
```php
// test/PyriChatAgentTest.php

class PyriChatAgentTest extends PHPUnit\Framework\TestCase
{
    public function testConversationContinuity()
    {
        $agent = new PyriChatAgent(1, 'book', 'book', 17);
        
        // First message - AI offers analysis
        $response1 = $agent->chatWithRAG("What is the role of the poem about Paisiy?");
        $this->assertStringContainsString("further analysis", $response1->getContent());
        
        // Second message - User says yes, should continue analysis
        $response2 = $agent->chatWithRAG("yes");
        $this->assertStringNotContainsString("spoiler", $response2->getContent());
        $this->assertStringNotContainsString("permission", $response2->getContent());
    }
    
    public function testSpoilerPermissionHandling()
    {
        $agent = new PyriChatAgent(1, 'book', 'book', 17);
        
        // User explicitly gives spoiler permission
        $agent->chatWithRAG("yes, show spoilers");
        
        // Next message should have spoiler permission
        $agent->setSpoilerPolicy(true);
        $response = $agent->chatWithRAG("What happens at the end?");
        $this->assertStringNotContainsString("[SPOILER_WARNING]", $response->getContent());
    }
}
```

#### 5.2 Integration Tests
```bash
# Test conversation persistence
curl -X POST http://localhost/api/chat -H "Content-Type: application/json" -d '{
  "message": "What is the main theme?",
  "conversation_type": "book",
  "context": {"entity_type": "book", "entity_id": 17},
  "user_id": 1
}'

# Test conversation continuity
curl -X POST http://localhost/api/chat -H "Content-Type: application/json" -d '{
  "message": "yes",
  "conversation_type": "book", 
  "context": {"entity_type": "book", "entity_id": 17},
  "user_id": 1
}'
```

## Implementation Timeline

### Day 1 (6 hours)
- **Morning (3h)**: Database schema creation and migration
- **Afternoon (3h)**: DatabaseChatHistory implementation and testing

### Day 2 (6 hours) 
- **Morning (3h)**: PyriChatAgent implementation
- **Afternoon (3h)**: Chat endpoint refactoring and testing

## Success Metrics

### Technical Validation
- [ ] `DatabaseChatHistory` extends NeuronAI `AbstractChatHistory` correctly
- [ ] All messages persist in new conversation tables
- [ ] Agent maintains context across multiple messages
- [ ] RAG integration works with agent-based approach
- [ ] Performance remains under 2 seconds per response

### User Experience Validation  
- [ ] "Yes" after analysis offer continues analysis (not spoiler dialog)
- [ ] Spoiler permissions work when explicitly given
- [ ] Conversation history persists across sessions
- [ ] All existing chat features continue to work
- [ ] No context loss during conversations

### Code Quality Validation
- [ ] Removed duplicate chat logic from old endpoints
- [ ] Follows NeuronAI best practices
- [ ] Comprehensive error handling and logging
- [ ] Unit tests pass for context management
- [ ] Integration tests validate end-to-end flow

## Rollback Plan

If issues arise:
1. **Database**: Migration rollback available (`vendor/bin/phinx rollback`)
2. **Code**: Git revert to previous working state
3. **Endpoints**: Old endpoints preserved as fallback
4. **Data**: Existing conversation data preserved in `rag_conversation_history` table

## Dependencies & Prerequisites

- NeuronAI library (already installed)
- Database migration capability (Phinx)
- Existing RAG foundation (completed in 025)
- Vector search functionality (completed in 025)

## Post-Implementation Tasks

1. **Monitor Performance**: Track response times and memory usage
2. **User Feedback**: Gather feedback on conversation continuity  
3. **Analytics**: Track conversation patterns and context retention
4. **Documentation**: Update API documentation and developer guides
5. **Training**: Brief team on new agent-based architecture