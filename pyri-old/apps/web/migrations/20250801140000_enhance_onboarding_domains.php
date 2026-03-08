<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EnhanceOnboardingDomains extends AbstractMigration
{
    /**
     * Enhance onboarding domains for better user experience
     * - Reset common domain flags
     * - Set comprehensive list of common domains  
     * - Add missing popular domains with proper Gutenberg mappings
     */
    public function up(): void
    {
        echo "Enhancing onboarding domains for better user experience...\n";
        
        // First, reset all domains to not common
        $this->execute("UPDATE default_intellectual_domains SET is_common = 0");
        
        // Set comprehensive list of common domains for better onboarding variety
        // These represent the most popular and accessible learning domains
        $commonDomains = [
            'Philosophy',
            'Psychology', 
            'Literature',
            'Technology',
            'Science',
            'History',
            'Education',
            'Self-Improvement',
            'Health & Medicine',
            'Art & Culture',
            'Business',
            'Environment'
        ];
        
        $domainsList = "'" . implode("', '", $commonDomains) . "'";
        $this->execute("
            UPDATE default_intellectual_domains 
            SET is_common = 1 
            WHERE domain_name IN ({$domainsList})
        ");
        
        echo "Set " . count($commonDomains) . " domains as common for onboarding.\n";
        
        // Add additional popular domains that might be missing with proper Gutenberg topic mappings
        $newDomains = [
            [
                'domain_name' => 'Spirituality',
                'domain_icon' => 'ti-om',
                'description' => 'Spiritual growth and mindfulness',
                'sort_order' => 18,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([14]) // Religion topic
            ],
            [
                'domain_name' => 'Creativity',
                'domain_icon' => 'ti-brush',
                'description' => 'Creative thinking and artistic expression',
                'sort_order' => 19,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([16, 17]) // Art, Music
            ],
            [
                'domain_name' => 'Communication',
                'domain_icon' => 'ti-message-circle',
                'description' => 'Communication skills and relationships',
                'sort_order' => 20,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([65, 64]) // Language & Communication, Journalism & Media
            ],
            [
                'domain_name' => 'Leadership',
                'domain_icon' => 'ti-crown',
                'description' => 'Leadership development and management',
                'sort_order' => 21,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([60, 12]) // Business & Management, Politics
            ],
            [
                'domain_name' => 'Finance',
                'domain_icon' => 'ti-coin',
                'description' => 'Personal finance and investing',
                'sort_order' => 22,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([11, 60]) // Economics, Business & Management
            ],
            [
                'domain_name' => 'Travel',
                'domain_icon' => 'ti-plane',
                'description' => 'Travel, culture, and exploration',
                'sort_order' => 23,
                'is_common' => 1,
                'gutenberg_topic_ids' => json_encode([21, 20]) // Travel, Geography
            ]
        ];
        
        foreach ($newDomains as $domain) {
            $this->execute("
                INSERT IGNORE INTO default_intellectual_domains 
                    (domain_name, domain_icon, description, is_active, sort_order, is_common, gutenberg_topic_ids)
                VALUES 
                    ('{$domain['domain_name']}', 
                     '{$domain['domain_icon']}', 
                     '{$domain['description']}', 
                     1, 
                     {$domain['sort_order']}, 
                     {$domain['is_common']}, 
                     '{$domain['gutenberg_topic_ids']}')
            ");
            echo "  Added domain: {$domain['domain_name']}\n";
        }
        
        echo "Enhanced onboarding domains migration completed!\n";
    }

    public function down(): void
    {
        echo "Reverting onboarding domain enhancements...\n";
        
        // Remove the domains we added
        $domainsToRemove = [
            'Spirituality', 'Creativity', 'Communication', 
            'Leadership', 'Finance', 'Travel'
        ];
        
        $domainsList = "'" . implode("', '", $domainsToRemove) . "'";
        $this->execute("DELETE FROM default_intellectual_domains WHERE domain_name IN ({$domainsList})");
        
        // Reset common flags to previous state (this would need to be customized based on your previous state)
        $this->execute("UPDATE default_intellectual_domains SET is_common = 0");
        
        // Set basic common domains
        $basicCommonDomains = ['Philosophy', 'Science', 'Literature', 'History', 'Technology'];
        $basicList = "'" . implode("', '", $basicCommonDomains) . "'";
        $this->execute("
            UPDATE default_intellectual_domains 
            SET is_common = 1 
            WHERE domain_name IN ({$basicList})
        ");
        
        echo "Reverted onboarding domain enhancements.\n";
    }
}
