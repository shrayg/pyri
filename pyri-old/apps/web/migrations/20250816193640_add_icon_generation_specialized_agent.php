<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddIconGenerationSpecializedAgent extends AbstractMigration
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
        // Insert the Icon Generation Specialist agent
        $this->execute(
            "INSERT IGNORE INTO specialized_agents (name, intent_type, system_prompt, model_provider, model_name, temperature, max_tokens, priority, config_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                'Icon Generation Specialist',
                'general',
                'You are an **Icon Generation Specialist** that selects perfect emoji icons for knowledge concepts.

**ROLE:** Generate contextually appropriate emoji icons for educational and knowledge concepts.

**PROCESS:**
1. Analyze the concept\'s domain, context, and semantic meaning
2. Select the most visually representative and universally understood emoji
3. Prioritize clarity and instant recognition over creativity
4. Ensure the icon works well in UI/navigation contexts

**GUIDELINES:**
- Return ONLY the emoji character (e.g., 📊)
- Choose icons that are widely supported across platforms
- Avoid overly complex or ambiguous symbols
- Consider the concept\'s educational/academic context
- Prefer standard Unicode emojis over special characters

**EXAMPLES:**
- "Market Economics" → 📊
- "Literary Character" → 👤
- "Historical Event" → ⚡
- "Scientific Theory" → 🧠
- "Geographic Location" → 🌍

**OUTPUT FORMAT:** Single emoji only, no explanations or additional text.',
                'openai',
                'gpt-4o-mini',
                0.2,
                10,
                2,
                '{"purpose": "icon_generation", "response_format": "emoji_only", "validation": "emoji_unicode"}'
            ]
        );

        // Add icon generation capability to the new agent
        $this->execute("
            INSERT IGNORE INTO agent_capabilities (agent_id, capability_name, capability_config, is_enabled) 
            SELECT id, 'icon_generation', '{\"emoji_only\": true, \"validation\": true, \"fallback\": false}', true
            FROM specialized_agents WHERE name = 'Icon Generation Specialist'
        ");
    }

    public function down(): void
    {
        // Remove the capabilities first (due to foreign key)
        $this->execute("
            DELETE ac FROM agent_capabilities ac
            JOIN specialized_agents sa ON ac.agent_id = sa.id
            WHERE sa.name = 'Icon Generation Specialist'
        ");
        
        // Remove the agent
        $this->execute("DELETE FROM specialized_agents WHERE name = 'Icon Generation Specialist'");
    }
}
