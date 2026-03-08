<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class PopulateGutenbergTopicMappings extends AbstractMigration
{
    /**
     * Populate Gutenberg topic mappings for all intellectual domains
     * This ensures all domains have proper topic mappings for book discovery
     * Uses actual topic IDs from gutenberg_topics table
     */
    public function up(): void
    {
        // Define mappings from intellectual domains to Gutenberg topic IDs
        // These IDs correspond to records in the gutenberg_topics table
        $mappings = [
            'Philosophy' => '[1,14]',         // philosophy, religion
            'Science' => '[2,27]',            // science, medicine
            'Technology' => '[26,2]',         // technology, science
            'Literature' => '[18,5]',         // literature, fiction
            'History' => '[3,4]',             // history, biography
            'Art & Culture' => '[16,17]',     // art, music
            'Psychology' => '[9,4]',          // psychology, biography
            'Politics' => '[12,11]',          // politics, economics
            'Economics' => '[11,12]',         // economics, politics
            'Health & Medicine' => '[27,2]',  // medicine, science
            'Education' => '[24,25]',         // education, reference
            'Environment' => '[36,2]',        // nature, science
            'Mathematics' => '[8,2]',         // mathematics, science
            'Business' => '[11,4]',           // economics, biography
            'Law' => '[13,12]',               // law, politics
            'Self-Improvement' => '[9,4]',    // psychology, biography
            'Parenting' => '[24,9]'           // education, psychology
        ];
        
        // Apply mappings
        foreach ($mappings as $domainName => $topicIdsJson) {
            $this->execute("
                UPDATE default_intellectual_domains 
                SET gutenberg_topic_ids = '$topicIdsJson' 
                WHERE domain_name = '$domainName'
            ");
        }
    }

    public function down(): void
    {
        // Clear all Gutenberg topic mappings
        $this->execute("
            UPDATE default_intellectual_domains 
            SET gutenberg_topic_ids = NULL
        ");
    }
}
