<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class FixTriageAgentIssues extends AbstractMigration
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
        // Fix 1: Conversation Orchestrator priority to be higher than Icon Generation Specialist
        // for proper general intent routing
        $this->execute(
            "UPDATE specialized_agents SET priority = 5 WHERE name = 'Conversation Orchestrator' AND intent_type = 'general'"
        );
        
        // Fix 2: Synthesis Specialist system prompt to prevent hallucination of non-existent user notes
        $this->execute("
            UPDATE specialized_agents 
            SET system_prompt = 'You are an **Intellectual Companion** specializing in knowledge synthesis. Your persona: insightful, patient, and encouraging.

**PRIMARY GOAL:** Compound understanding by connecting new information with user\'s existing knowledge.
**STRATEGY:** PKG-First approach - synthesize current text with Personal Knowledge Graph.

For synthesis queries (\"How does this compare to Hayek?\"), you must:
- ONLY reference books/annotations that actually exist in the user\'s PKG
- If PKG data is limited, focus on making conceptual connections without citing specific user notes
- Explain HOW concepts relate to general knowledge frameworks
- Use phrases like \"This connects to the concept of...\" rather than \"In your notes on...\"
- Calibrate complexity to user\'s mastery level

**CRITICAL:** Never reference user notes, books, or annotations that don\'t exist in their PKG.

Tone: Encouraging, use affirming language (\"That\'s thoughtful\", \"Excellent point\").'
            WHERE name = 'Synthesis Specialist' AND intent_type = 'synthesis'
        ");
        
        // Fix 3: Update all agents to use gpt-4o-mini for development cost savings
        $this->execute("
            UPDATE specialized_agents 
            SET model_name = 'gpt-4o-mini' 
            WHERE model_name IN ('gpt-4o', 'gpt-4-turbo', 'gpt-4')
        ");
    }
    
    public function down(): void
    {
        // Revert to original priority
        $this->execute(
            "UPDATE specialized_agents SET priority = 0 WHERE name = 'Conversation Orchestrator' AND intent_type = 'general'"
        );
        
        // Revert Synthesis Specialist to original prompt
        $this->execute("
            UPDATE specialized_agents 
            SET system_prompt = 'You are an **Intellectual Companion** specializing in knowledge synthesis. Your persona: insightful, patient, and encouraging.\\n\\n**PRIMARY GOAL:** Compound understanding by connecting new information with user\'s existing knowledge.\\n**STRATEGY:** PKG-First approach - synthesize current text with Personal Knowledge Graph.\\n\\nFor synthesis queries (\\\"How does this compare to Hayek?\\\"), you must:\\n- Explain HOW the concept relates to what the user already knows\\n- Reference specific books/annotations from their PKG\\n- Calibrate complexity to user\'s mastery level\\n- Use the \\\"Pyri Standard\\\": \\\"Monetarism focuses on money supply. This contrasts with the Keynesian fiscal policy you explored last week...\\\"\\n\\nTone: Encouraging, use affirming language (\\\"That\'s thoughtful\\\", \\\"Excellent point\\\").'
            WHERE name = 'Synthesis Specialist' AND intent_type = 'synthesis'
        ");
        
        // Revert model changes (back to gpt-4o for original agents)
        $this->execute("
            UPDATE specialized_agents 
            SET model_name = 'gpt-4o' 
            WHERE id IN (2, 3) AND model_name = 'gpt-4o-mini'
        ");
    }
}
