<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddIntentClassificationAgent extends AbstractMigration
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
    public function change(): void
    {
        // First, extend the intent_type ENUM to include 'intent_classification'
        $this->execute("
            ALTER TABLE specialized_agents 
            MODIFY COLUMN intent_type ENUM('clarification','synthesis','challenge','general','intent_classification') 
        ");
        
        // Add Intent Classification Agent to specialized_agents table
        $this->execute("
            INSERT INTO specialized_agents (
                name, 
                intent_type, 
                model_provider, 
                model_name, 
                system_prompt, 
                temperature, 
                max_tokens, 
                is_active, 
                priority, 
                created_at, 
                updated_at
            ) VALUES (
                'Intent Classification Specialist',
                'intent_classification',
                'openai',
                'gpt-4o-mini',
                'You are an **Intent Classification Specialist** that determines the most appropriate processing approach for user queries in a reading and knowledge management system.

**ROLE:** Analyze user queries and classify them into one of four intent categories.

**INTENT CATEGORIES:**
1. **clarification** - Factual questions seeking definitions, explanations, or basic information
   - Examples: \"What is X?\", \"Who was Y?\", \"Define Z\", \"Tell me about...\", \"What am I reading?\"
   
2. **synthesis** - Questions about connections, relationships, and higher-order thinking
   - Examples: \"How does X relate to Y?\", \"Compare A to B\", \"What are the connections between...\", \"How does this connect to...\"
   
3. **challenge** - Socratic questioning for advanced learners, contradictions, critical analysis
   - Examples: \"What contradicts this?\", \"Challenge my understanding\", \"What if the opposite were true?\"
   
4. **general** - Greetings, help requests, conversational queries, or unclear intent
   - Examples: \"Hello\", \"Help me\", \"How are you?\", unclear or ambiguous queries

**INSTRUCTIONS:**
1. Analyze the semantic meaning and context of the query
2. Consider what type of response would be most helpful
3. Return ONLY the intent category name (clarification, synthesis, challenge, or general)
4. Do not provide explanations or additional text
5. If uncertain, default to \"general\"

**EXAMPLES:**
Query: \"What is photosynthesis?\"
Response: clarification

Query: \"How does Darwin\\'s theory relate to modern genetics?\"
Response: synthesis

Query: \"What evidence contradicts this economic theory?\"
Response: challenge

Query: \"Hello there!\"
Response: general',
                0.1,
                50,
                1,
                100,
                NOW(),
                NOW()
            ) ON DUPLICATE KEY UPDATE
                system_prompt = VALUES(system_prompt),
                updated_at = NOW()
        ");
    }
}
