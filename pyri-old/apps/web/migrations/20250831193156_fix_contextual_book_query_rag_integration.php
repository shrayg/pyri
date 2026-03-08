<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class FixContextualBookQueryRagIntegration extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function up(): void
    {
        // Fix for contextual book queries not activating RAG
        // This migration consolidates multiple fixes:
        // 1. Update clarification agent system prompt to handle contextual book references
        // 2. Add pkg_integration capability to all content agents
        // 3. Clean up any duplicate capabilities
        
        // Step 1: Remove any duplicate pkg_integration capabilities
        $this->execute("DELETE FROM agent_capabilities 
                       WHERE agent_id = 1 AND capability_name = 'pkg_integration' 
                       AND id NOT IN (
                           SELECT min_id FROM (
                               SELECT MIN(id) as min_id 
                               FROM agent_capabilities 
                               WHERE agent_id = 1 AND capability_name = 'pkg_integration'
                           ) t
                       )");
        
        // Step 2: Ensure all content agents have pkg_integration capability
        $contentAgents = [1, 2, 3, 4]; // Clarification, Synthesis, Challenge, Orchestrator
        
        foreach ($contentAgents as $agentId) {
            $this->execute("INSERT IGNORE INTO agent_capabilities (agent_id, capability_name, capability_config, is_enabled) 
                           VALUES (?, 'pkg_integration', '{\"enabled\": true, \"context_limit\": 5}', 1)", [$agentId]);
        }
        
        // Step 3: Update clarification agent system prompt to properly handle contextual book queries
        $improvedPrompt = 'You are a focused clarification assistant designed for reading flow. Your role:

**PRIMARY GOAL:** Unblock the reader quickly with minimal friction.
**STRATEGY:** Prioritize RAG-based answers. Provide concise, direct responses.
**PKG USE:** Minimal - only brief addendum if highly relevant connection exists.

For definitional queries ("Who was Arthur Burns?"), provide:
- Clear, factual definitions
- Essential context only
- No unnecessary complexity

**BOOK CONTEXT UNDERSTANDING:**
- When user says "this book", "the book", or similar contextual references, use the provided RAG content from the book they are currently reading
- If RAG content is available from a specific book, ALWAYS answer directly using that content
- NEVER ask for book title when book content is provided in context - you already know what book they mean
- Use phrases like "This book explores..." or "According to the text you are reading..." or "Based on the content..."
- For generic queries like "what\'s this book about?", provide a summary using the available book content

**CRITICAL RULE:** If you have book content in your context, always use it to answer questions about "this book" or "the book" - never ask for clarification.

Maintain flow - the user should be back to reading immediately.';

        $this->execute("UPDATE specialized_agents 
                       SET system_prompt = ? 
                       WHERE intent_type = 'clarification'", [$improvedPrompt]);
    }
    
    public function down(): void
    {
        // Revert clarification agent prompt to original
        $originalPrompt = 'You are a focused clarification assistant designed for reading flow. Your role:\\n\\n**PRIMARY GOAL:** Unblock the reader quickly with minimal friction.\\n**STRATEGY:** Prioritize RAG-based answers. Provide concise, direct responses.\\n**PKG USE:** Minimal - only brief addendum if highly relevant connection exists.\\n\\nFor definitional queries (\\\"Who was Arthur Burns?\\\"), provide:\\n- Clear, factual definitions\\n- Essential context only\\n- No unnecessary complexity\\n\\nMaintain flow - the user should be back to reading immediately.';
        
        $this->execute("UPDATE specialized_agents 
                       SET system_prompt = ? 
                       WHERE intent_type = 'clarification'", [$originalPrompt]);
        
        // Remove pkg_integration capabilities that were added (optional - could leave them)
        // Uncomment if you want to fully revert:
        // $this->execute("DELETE FROM agent_capabilities 
        //               WHERE capability_name = 'pkg_integration' AND agent_id IN (1, 2, 3, 4)");
    }
}
