# Pyri Chat Agent Testing

## Unit Tests for Feature 025c

This directory contains comprehensive unit tests for the PyriChatAgent and DatabaseChatHistory components, validating the core functionality of the NeuronAI-based chat system.

## Test Structure

```
tests/
├── Unit/
│   ├── PyriChatAgentTest.php         # Core agent functionality tests
│   └── DatabaseChatHistoryTest.php   # Chat history persistence tests
├── bootstrap.php                     # Test environment setup
└── reports/                          # Test output reports
```

## Running Tests

### PHPUnit (Full Test Suite)
```bash
# Run all tests
./vendor/bin/phpunit

# Run specific test groups
./vendor/bin/phpunit --group core
./vendor/bin/phpunit --group spoilers
./vendor/bin/phpunit --group conversation

# Run specific test suites
./vendor/bin/phpunit --testsuite PyriChatAgent
./vendor/bin/phpunit --testsuite DatabaseChatHistory
```

### Simple Test Runner (Lightweight)
```bash
# Run core functionality tests without PHPUnit complexity
php run_agent_tests.php
```

## Test Coverage

### PyriChatAgentTest.php
- ✅ Agent inheritance and instantiation
- ✅ Basic conversation functionality  
- ✅ **Core Feature**: "Yes" response handling
- ✅ Spoiler permission detection
- ✅ Spoiler query detection
- ✅ Book context management
- ✅ Context persistence across messages
- ✅ Error handling and validation

### DatabaseChatHistoryTest.php
- ✅ NeuronAI AbstractChatHistory compliance
- ✅ Message storage and retrieval
- ✅ Conversation persistence
- ✅ Context window management
- ✅ Message encryption/decryption
- ✅ Conversation metadata handling

## Test Results (Latest)

**Date**: 2025-08-13  
**Status**: ✅ ALL TESTS PASSING  
**Coverage**: 9/9 core tests (100%)

### Key Validations
1. **"Yes" Response Issue**: ✅ RESOLVED - Simple "yes" continues conversation, doesn't trigger spoiler warnings
2. **NeuronAI Integration**: ✅ CONFIRMED - Proper Agent and ChatHistory implementation
3. **Context Management**: ✅ VALIDATED - Conversations maintain context across messages
4. **Spoiler Detection**: ✅ WORKING - Distinguishes explicit permissions from simple responses

## Requirements

- PHP 8.0+
- PHPUnit 9.6+ (installed via Composer)
- NEURON_AI_API_KEY configured in environment
- MySQL database with conversation tables

## Configuration

Tests use the same configuration as the main application but with:
- `APP_ENV=testing`
- Isolated test data (user IDs 998-1005)
- Automatic cleanup after tests

## Notes

- Tests require API access for full conversation testing
- Some tests may be skipped if API key is not configured
- Test data is automatically cleaned up to prevent interference
- PHPUnit configuration includes detailed reporting and coverage options