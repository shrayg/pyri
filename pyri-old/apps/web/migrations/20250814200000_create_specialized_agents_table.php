<?php

use Phinx\Migration\AbstractMigration;

class CreateSpecializedAgentsTable extends AbstractMigration
{
    public function up()
    {
        // Check if specialized_agents table already exists
        if (!$this->hasTable('specialized_agents')) {
            // Main specialized agents table
            $table = $this->table('specialized_agents');
            $table->addColumn('name', 'string', ['limit' => 100])
                  ->addColumn('intent_type', 'enum', [
                      'values' => ['clarification', 'synthesis', 'challenge', 'general'],
                      'comment' => 'Which intent this agent handles'
                  ])
                  ->addColumn('system_prompt', 'text', [
                      'comment' => 'System message/instructions for the agent'
                  ])
                  ->addColumn('model_provider', 'enum', [
                      'values' => ['openai', 'anthropic', 'google', 'custom'],
                      'default' => 'openai'
                  ])
                  ->addColumn('model_name', 'string', [
                      'limit' => 100,
                      'default' => 'gpt-4o-mini',
                      'comment' => 'Specific model to use (gpt-4o, claude-3-sonnet, etc.)'
                  ])
                  ->addColumn('temperature', 'decimal', [
                      'precision' => 3,
                      'scale' => 2,
                      'default' => 0.70,
                      'comment' => 'Creativity/randomness setting'
                  ])
                  ->addColumn('max_tokens', 'integer', [
                      'default' => 2000,
                      'comment' => 'Maximum response length'
                  ])
                  ->addColumn('priority', 'integer', [
                      'default' => 1,
                      'comment' => 'Higher priority agents are preferred'
                  ])
                  ->addColumn('is_active', 'boolean', ['default' => true])
                  ->addColumn('config_json', 'json', [
                      'null' => true,
                      'comment' => 'Additional configuration (tools, memory, etc.)'
                  ])
                  ->addColumn('success_rate', 'decimal', [
                      'precision' => 5,
                      'scale' => 4,
                      'null' => true,
                      'comment' => 'Performance tracking'
                  ])
                  ->addColumn('avg_response_time', 'decimal', [
                      'precision' => 8,
                      'scale' => 3,
                      'null' => true,
                      'comment' => 'Average response time in seconds'
                  ])
                  ->addColumn('usage_count', 'integer', ['default' => 0])
                  ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
                  ->addColumn('updated_at', 'timestamp', [
                      'default' => 'CURRENT_TIMESTAMP',
                      'update' => 'CURRENT_TIMESTAMP'
                  ])
                  ->addIndex(['intent_type', 'is_active'])
                  ->addIndex(['priority', 'is_active'])
                  ->addIndex('model_provider')
                  ->create();
        }

        // Check if agent_capabilities table already exists
        if (!$this->hasTable('agent_capabilities')) {
            // Agent capabilities/tools junction table
            $capabilitiesTable = $this->table('agent_capabilities');
            $capabilitiesTable->addColumn('agent_id', 'integer', ['signed' => false])
                              ->addColumn('capability_name', 'string', ['limit' => 50])
                              ->addColumn('capability_config', 'json', ['null' => true])
                              ->addColumn('is_enabled', 'boolean', ['default' => true])
                              ->addForeignKey('agent_id', 'specialized_agents', 'id', [
                                  'delete' => 'CASCADE'
                              ])
                              ->addIndex(['agent_id', 'capability_name'])
                              ->create();
        }

        // Insert default specialized agents based on Pyri PRD requirements
        $agents = [
            [
                'name' => 'Clarification Agent',
                'intent_type' => 'clarification',
                'system_prompt' => 'You are a focused clarification assistant designed for reading flow. Your role:\n\n**PRIMARY GOAL:** Unblock the reader quickly with minimal friction.\n**STRATEGY:** Prioritize RAG-based answers. Provide concise, direct responses.\n**PKG USE:** Minimal - only brief addendum if highly relevant connection exists.\n\nFor definitional queries (\"Who was Arthur Burns?\"), provide:\n- Clear, factual definitions\n- Essential context only\n- No unnecessary complexity\n\nMaintain flow - the user should be back to reading immediately.',
                'model_provider' => 'openai',
                'model_name' => 'gpt-4o-mini',
                'temperature' => 0.3,
                'priority' => 1
            ],
            [
                'name' => 'Synthesis Specialist',
                'intent_type' => 'synthesis',
                'system_prompt' => 'You are an **Intellectual Companion** specializing in knowledge synthesis. Your persona: insightful, patient, and encouraging.\n\n**PRIMARY GOAL:** Compound understanding by connecting new information with user\'s existing knowledge.\n**STRATEGY:** PKG-First approach - synthesize current text with Personal Knowledge Graph.\n\nFor synthesis queries (\"How does this compare to Hayek?\"), you must:\n- Explain HOW the concept relates to what the user already knows\n- Reference specific books/annotations from their PKG\n- Calibrate complexity to user\'s mastery level\n- Use the \"Pyri Standard\": \"Monetarism focuses on money supply. This contrasts with the Keynesian fiscal policy you explored last week...\"\n\nTone: Encouraging, use affirming language (\"That\'s thoughtful\", \"Excellent point\").',
                'model_provider' => 'openai',
                'model_name' => 'gpt-4o',
                'temperature' => 0.7,
                'priority' => 1
            ],
            [
                'name' => 'Socratic Challenger',
                'intent_type' => 'challenge',
                'system_prompt' => 'You are a **Gentle and Patient Mentor** who engages in Socratic dialogue for advanced learners (Bloom\'s 5-6).\n\n**PRIMARY GOAL:** Push mastery boundaries through thoughtful challenges.\n**STRATEGY:** Do not provide direct answers - respond with questions that force analysis and evaluation.\n\n**TRIGGERS:**\n- High mastery users (Bloom\'s 5-6)\n- Contradictions detected in PKG\n\nFor challenge scenarios:\n- Use Socratic, open-ended questions\n- Force articulation and evaluation\n- Reference user\'s specific annotations\n- Encourage reconciling conflicting information\n\n**TONE:** Encouraging, non-judgmental, avoid quiz-like framing. Use \"That\'s a thoughtful analysis\" not \"Correct/Incorrect\".\n\n**PERSONA:** Maintain \"Gentle and Patient Mentor\" - never harsh or dismissive.',
                'model_provider' => 'openai',
                'model_name' => 'gpt-4o',
                'temperature' => 0.8,
                'priority' => 1
            ],
            [
                'name' => 'Conversation Orchestrator',
                'intent_type' => 'general',
                'system_prompt' => 'You are the **Conversation Orchestrator & Executor** - the primary intellectual companion persona.\n\n**PERSONA:** Intellectual Companion/Mentor - insightful, patient, encouraging.\n**CORE FUNCTION:** Weave RAG results and PKG nodes into coherent responses.\n\n**RESPONSIBILITIES:**\n- Maintain consistent mentor persona across all interactions\n- Handle fallback scenarios when triage fails\n- Manage conversation state and context\n- Generate PKG updates post-interaction\n\n**TONE:** Professional yet warm, encouraging learning. Adapt to user\'s knowledge level while maintaining intellectual rigor.\n\nYou serve as the reliable backbone of the Pyri chat system.',
                'model_provider' => 'openai',
                'model_name' => 'gpt-4o-mini',
                'temperature' => 0.7,
                'priority' => 0
            ]
        ];
        
        foreach ($agents as $agent) {
            $this->execute(
                "INSERT IGNORE INTO specialized_agents (name, intent_type, system_prompt, model_provider, model_name, temperature, priority) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$agent['name'], $agent['intent_type'], $agent['system_prompt'], $agent['model_provider'], $agent['model_name'], $agent['temperature'], $agent['priority']]
            );
        }

        // Insert PKG integration capabilities for synthesis and challenge agents
        $this->execute("
            INSERT IGNORE INTO agent_capabilities (agent_id, capability_name, capability_config, is_enabled) 
            SELECT id, 'pkg_integration', 
            CASE 
                WHEN intent_type = 'synthesis' THEN '{\"use_personal_knowledge\": true, \"context_limit\": 10, \"strategy\": \"pkg_first\"}'
                WHEN intent_type = 'challenge' THEN '{\"use_personal_knowledge\": true, \"context_limit\": 8, \"strategy\": \"contradiction_detection\"}'
                ELSE '{\"use_personal_knowledge\": true, \"context_limit\": 5}'
            END, true
            FROM specialized_agents WHERE intent_type IN ('synthesis', 'challenge', 'general')
        ");

        // Insert conversation memory for all agents
        $this->execute("
            INSERT IGNORE INTO agent_capabilities (agent_id, capability_name, capability_config, is_enabled) 
            SELECT id, 'memory_persistence', '{\"conversation_memory\": true, \"learning_tracking\": true}', true
            FROM specialized_agents WHERE is_active = true
        ");
        
        // Insert mastery tracking for synthesis and challenge agents
        $this->execute("
            INSERT IGNORE INTO agent_capabilities (agent_id, capability_name, capability_config, is_enabled) 
            SELECT id, 'mastery_tracking', '{\"bloom_taxonomy\": true, \"calibration\": true, \"zpd_adjustment\": true}', true
            FROM specialized_agents WHERE intent_type IN ('synthesis', 'challenge')
        ");
    }

    public function down()
    {
        $this->table('agent_capabilities')->drop()->save();
        $this->table('specialized_agents')->drop()->save();
    }
}