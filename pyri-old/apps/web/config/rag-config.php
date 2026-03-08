<?php

/**
 * RAG (Retrieval-Augmented Generation) Configuration
 * 
 * This file contains all configurable parameters for the RAG system.
 * It can be customized for different LLM providers and use cases.
 */

return [
    // Context Retrieval Settings
    'retrieval' => [
        'max_chunks_default' => 5,
        'max_chunks_limit' => 20,
        'similarity_threshold_default' => 0.75,
        'similarity_threshold_min' => 0.5,
        'context_strategies' => ['relevance_first', 'diversity', 'chronological'],
        'default_strategy' => 'relevance_first'
    ],
    
    // Token Management
    'tokens' => [
        'max_context_tokens' => 4000,
        'max_prompt_tokens' => 6000,
        'max_response_tokens' => 2000,
        'token_estimation_ratio' => 4 // 1 token ≈ 4 characters
    ],
    
    // Prompt Templates
    'prompts' => [
        'system_message' => 'You are a helpful assistant that provides accurate, well-sourced answers based on the provided context.',
        'citation_instructions' => 'Always cite your sources using [Source N] format when referencing the context.',
        'no_context_response' => 'I apologize, but I couldn\'t find relevant information in the available sources to answer your question.',
        'confidence_threshold' => 0.7 // Minimum confidence to provide an answer
    ],
    
    // LLM Provider Settings (examples for different providers)
    'llm_providers' => [
        'openai' => [
            'models' => [
                'gpt-4' => [
                    'max_tokens' => 8192,
                    'temperature_default' => 0.7,
                    'cost_per_1k_input' => 0.03,
                    'cost_per_1k_output' => 0.06
                ],
                'gpt-3.5-turbo' => [
                    'max_tokens' => 4096,
                    'temperature_default' => 0.7,
                    'cost_per_1k_input' => 0.001,
                    'cost_per_1k_output' => 0.002
                ]
            ],
            'default_model' => 'gpt-3.5-turbo'
        ],
        'anthropic' => [
            'models' => [
                'claude-3-opus' => [
                    'max_tokens' => 200000,
                    'temperature_default' => 0.7,
                    'cost_per_1k_input' => 0.015,
                    'cost_per_1k_output' => 0.075
                ],
                'claude-3-sonnet' => [
                    'max_tokens' => 200000,
                    'temperature_default' => 0.7,
                    'cost_per_1k_input' => 0.003,
                    'cost_per_1k_output' => 0.015
                ]
            ],
            'default_model' => 'claude-3-sonnet'
        ],
        'local' => [
            'models' => [
                'llama2-7b' => [
                    'max_tokens' => 4096,
                    'temperature_default' => 0.7,
                    'cost_per_1k_input' => 0,
                    'cost_per_1k_output' => 0
                ]
            ],
            'default_model' => 'llama2-7b',
            'api_endpoint' => 'http://localhost:11434/api/generate'
        ]
    ],
    
    // Response Processing
    'response' => [
        'citation_formats' => ['inline', 'footnote', 'endnote'],
        'default_citation_format' => 'inline',
        'include_confidence_score' => true,
        'include_sources' => true,
        'max_response_length' => 10000 // characters
    ],
    
    // Conversation Management
    'conversation' => [
        'max_history_turns' => 10,
        'history_summary_threshold' => 5, // Summarize after N turns
        'session_timeout' => 3600, // 1 hour in seconds
        'save_conversations' => true
    ],
    
    // Rate Limiting
    'rate_limits' => [
        'queries_per_hour' => 100,
        'queries_per_day' => 1000,
        'concurrent_requests' => 5
    ],
    
    // Caching
    'cache' => [
        'enable_context_cache' => true,
        'context_cache_ttl' => 3600, // 1 hour
        'enable_response_cache' => false, // Disable by default for dynamic content
        'response_cache_ttl' => 300 // 5 minutes
    ],
    
    // Security
    'security' => [
        'sanitize_queries' => true,
        'max_query_length' => 1000,
        'filter_sensitive_content' => true,
        'log_all_queries' => true
    ],
    
    // Integration Examples
    'integration_examples' => [
        'openai_php' => [
            'package' => 'openai-php/client',
            'version' => '^0.7',
            'example' => <<<'CODE'
$client = OpenAI::client($_ENV['OPENAI_API_KEY']);
$result = $client->chat()->create([
    'model' => 'gpt-3.5-turbo',
    'messages' => [
        ['role' => 'user', 'content' => $prompt],
    ],
]);
$response = $result->choices[0]->message->content;
CODE
        ],
        'anthropic_php' => [
            'package' => 'anthropic-php/client',
            'version' => '^0.1',
            'example' => <<<'CODE'
$client = Anthropic::client($_ENV['ANTHROPIC_API_KEY']);
$result = $client->messages()->create([
    'model' => 'claude-3-sonnet-20240229',
    'max_tokens' => 1024,
    'messages' => [
        ['role' => 'user', 'content' => $prompt]
    ]
]);
$response = $result->content[0]->text;
CODE
        ],
        'ollama_local' => [
            'package' => 'none',
            'version' => 'n/a',
            'example' => <<<'CODE'
$ch = curl_init('http://localhost:11434/api/generate');
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'model' => 'llama2',
    'prompt' => $prompt,
    'stream' => false
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$result = json_decode(curl_exec($ch), true);
$response = $result['response'];
CODE
        ]
    ],
    
    // Monitoring and Analytics
    'monitoring' => [
        'track_token_usage' => true,
        'track_costs' => true,
        'track_performance' => true,
        'alert_thresholds' => [
            'high_cost_per_query' => 0.50, // Alert if query costs > $0.50
            'slow_response_time' => 5000, // Alert if response > 5 seconds
            'low_confidence_score' => 0.5 // Alert if confidence < 0.5
        ]
    ]
];