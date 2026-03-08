# Feature 025c: Pyri Chat with NeuronAI Agent

**Status**: Planning  
**Priority**: High  
**Dependencies**: Feature 025 (Vector Database) - Steps 1-10 completed  
**Related**: Feature 025b (Pyri Assistant Frontend)  

## Overview

Refactor the Pyri chat system to use NeuronAI Agent classes for proper conversational context management, replacing the current custom chat implementation with a proper agent-based architecture that maintains context across conversations.

## Problem Statement

The current chat implementation (`api/_chat.php`) has several issues:
1. **Context Loss**: User says "yes" after AI offers further analysis, but system interprets as spoiler permission instead of continuing conversation
2. **Spaghetti Code**: Manual message construction and custom history management instead of using NeuronAI's built-in conversation handling
3. **Missing Agent Benefits**: Not leveraging NeuronAI Agent's context window management, message serialization, and conversational flow
4. **Custom History Issues**: `DatabaseChatHistory` class has database schema mismatches causing errors

## Goals

1. **Implement Step 11** from 025-vector-database-book-parser-plan: Create proper chat conversation system using neuron.ai
2. **Refactor Chat Endpoints**: Replace custom chat logic with NeuronAI Agent architecture
3. **Fix Context Management**: Proper conversation flow where "yes" means "continue analysis" not "reset to spoiler mode"
4. **Consolidate Chat APIs**: Unify `_chat.php`, `_chat_simple.php`, `_chat_conversation.php` under single agent-based system
5. **Maintain RAG Integration**: Keep existing vector search and RAG capabilities while improving conversation management

## User Stories

### As a Reader
- **Context Continuity**: When AI offers "Would you like further analysis?" and I say "yes", it should continue the analysis - not ask for spoiler permission again
- **Natural Conversation**: Chat should feel like talking to a knowledgeable companion who remembers our conversation flow
- **Consistent Experience**: All chat interfaces should behave the same way with proper context management

### As a Developer  
- **Clean Architecture**: Chat system should use proper NeuronAI Agent patterns instead of custom implementations
- **Maintainable Code**: Single agent-based system instead of multiple custom chat endpoints
- **Extensible Design**: Easy to add new conversation types and agent behaviors

## Technical Requirements

### Architecture Changes
1. **Complete Step 11**: Implement `DatabaseChatHistory` extending `AbstractChatHistory` from neuron.ai
2. **Create Chat Agent**: `PyriChatAgent` extending NeuronAI `Agent` class with book-specific capabilities
3. **Refactor Endpoints**: Replace custom chat implementations with agent-based approach
4. **Database Schema**: Create proper conversation tables for NeuronAI message storage
5. **Context Management**: Proper conversation state management using NeuronAI's built-in features

### Core Components

#### 1. Pyri Chat Agent
```php
class PyriChatAgent extends \NeuronAI\Agent
{
    public function __construct(int $userId, string $conversationType = 'general');
    public function setBookContext(int $bookId): self;
    public function setSpoilerPolicy(bool $allowSpoilers = false): self;
    public function chatWithRAG(string $message): Message;
}
```

#### 2. Enhanced Database Chat History  
```php
class DatabaseChatHistory extends \NeuronAI\Chat\History\AbstractChatHistory
{
    // Proper MySQL storage with NeuronAI message serialization
    // User-specific conversations with encryption
    // Context persistence across sessions
}
```

#### 3. Conversation Database Tables
```sql
CREATE TABLE conversations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    conversation_key VARCHAR(255) NOT NULL,
    conversation_type ENUM('book', 'writing', 'knowledge_graph', 'general') NOT NULL,
    context_entity_type VARCHAR(50) NULL,
    context_entity_id INT NULL,
    context_metadata JSON NULL,
    total_messages INT DEFAULT 0,
    total_tokens INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uk_conversation_key (conversation_key),
    INDEX idx_conversations_user_id (user_id),
    INDEX idx_conversations_type (conversation_type)
);

CREATE TABLE conversation_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    role ENUM('system', 'user', 'assistant', 'tool') NOT NULL,
    content TEXT NOT NULL COMMENT 'Encrypted message content',
    metadata JSON NULL,
    token_count INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
    INDEX idx_messages_conversation_id (conversation_id),
    INDEX idx_messages_role (role),
    INDEX idx_messages_created_at (created_at)
);
```

## Success Criteria

### Technical Validation
- [ ] All chat endpoints use NeuronAI Agent instead of custom implementation
- [ ] `DatabaseChatHistory` properly extends NeuronAI `AbstractChatHistory`  
- [ ] Conversation context persists across multiple messages
- [ ] RAG integration continues to work with agent-based approach
- [ ] "Yes" responses are interpreted contextually, not as spoiler permissions

### User Experience Validation
- [ ] User says "yes" after AI offers analysis → AI continues analysis (not spoiler dialog)
- [ ] Conversation feels natural with proper context flow
- [ ] All existing chat features continue to work
- [ ] Response times remain under 2 seconds
- [ ] No context loss during long conversations

### Code Quality Validation
- [ ] Remove duplicate/custom chat logic from multiple endpoints
- [ ] Follow NeuronAI best practices for agent implementation
- [ ] Proper error handling and graceful degradation
- [ ] Comprehensive logging for debugging conversation issues
- [ ] Unit tests for agent behavior and context management

## Implementation Plan

See: [plans/025c-pyri-chat-with-neuron-agent-plan.md](plans/025c-pyri-chat-with-neuron-agent-plan.md)

## Risks & Mitigation

### Technical Risks
- **Breaking Changes**: Refactoring chat system might break existing functionality
  - *Mitigation*: Implement side-by-side, extensive testing before switching over
- **Performance Impact**: Agent overhead might slow down responses  
  - *Mitigation*: Benchmark against current implementation, optimize as needed
- **Context Window Management**: Large conversations might hit token limits
  - *Mitigation*: NeuronAI handles this automatically with `contextWindow` configuration

### User Experience Risks
- **Conversation Continuity**: Users might lose existing conversation history
  - *Mitigation*: Migrate existing conversations to new schema
- **Feature Regression**: Some current features might not work initially
  - *Mitigation*: Feature parity checklist and extensive testing

## Dependencies

- **Feature 025**: Vector Database (Steps 1-10 completed) - Required for RAG integration
- **NeuronAI Library**: Already installed, need to utilize Agent classes properly
- **Database Schema**: New conversation tables need migration

## Timeline

**Estimated**: 8-12 hours (1-2 days)
- Planning & Analysis: 2 hours
- Database Schema & Migration: 2 hours  
- Agent Implementation: 4 hours
- Endpoint Refactoring: 3 hours
- Testing & Validation: 2 hours

## Out of Scope

- Advanced conversation features (voice, multi-modal)
- Conversation analytics and insights
- Multi-user conversations or collaboration
- Conversation export/import functionality

## Future Enhancements

- **Conversation Memory**: Long-term memory across sessions
- **Context Summarization**: Automatic context compression for long conversations
- **Conversation Analytics**: Track conversation patterns and user engagement
- **Multi-Agent Conversations**: Different agents for different domains