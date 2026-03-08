<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class EnhanceGutenbergCategories extends AbstractMigration
{
    /**
     * Add missing official Gutenberg categories and improve domain mappings
     * Based on official categories from https://www.gutenberg.org/ebooks/categories
     */
    public function up(): void
    {
        echo "Adding missing official Gutenberg categories...\n";
        
        // Add missing official Gutenberg categories
        $missingCategories = [
            // Literature categories
            ['novels', 'Novels', 'Novel-length fictional works', 'fiction', 645],
            ['biographies', 'Biographies', 'Life stories and biographical works', 'biography', 643],
            ['american-literature', 'American Literature', 'Literature from American authors', 'fiction', 654],
            ['british-literature', 'British Literature', 'Literature from British authors', 'fiction', 653],
            ['short-stories', 'Short Stories', 'Short fictional works', 'fiction', 634],
            ['mythology', 'Mythology & Folklore', 'Mythological and folkloric tales', 'fiction', 646],
            
            // Science & Technology categories
            ['physics', 'Physics', 'Physics and physical sciences', 'science', 667],
            ['chemistry', 'Chemistry', 'Chemistry and biochemistry', 'science', 668],
            ['biology', 'Biology', 'Biology and life sciences', 'science', 669],
            ['engineering', 'Engineering', 'Engineering and technology', 'science', 671],
            ['research-methods', 'Research Methods', 'Research methods and statistics', 'science', 673],
            ['environmental-issues', 'Environmental Issues', 'Environmental science and issues', 'science', 685],
            
            // History categories
            ['history-ancient', 'Ancient History', 'Ancient historical periods', 'history', 659],
            ['history-modern', 'Modern History', 'Modern historical periods (1750+)', 'history', 662],
            ['history-american', 'American History', 'History of America', 'history', 656],
            ['history-british', 'British History', 'History of Britain', 'history', 657],
            ['history-european', 'European History', 'History of Europe', 'history', 658],
            ['history-medieval', 'Medieval History', 'Medieval and Middle Ages history', 'history', 660],
            ['history-warfare', 'Military History', 'History of warfare and military', 'history', 665],
            ['archaeology', 'Archaeology', 'Archaeological studies and findings', 'history', 686],
            
            // Social Sciences categories
            ['business', 'Business & Management', 'Business and management studies', 'non-fiction', 695],
            ['gender-studies', 'Gender Studies', 'Gender and sexuality studies', 'non-fiction', 690],
            ['family', 'Family Relations', 'Parenthood and family relations', 'non-fiction', 701],
            
            // Arts & Culture categories
            ['architecture', 'Architecture', 'Architectural design and history', 'non-fiction', 674],
            ['journalism', 'Journalism & Media', 'Journalism, media, and writing', 'non-fiction', 698],
            ['language', 'Language & Communication', 'Language and communication studies', 'non-fiction', 687],
            ['essays', 'Essays & Letters', 'Essays, letters, and speeches', 'non-fiction', 647],
            
            // Health & Medicine categories
            ['health', 'Health & Medicine', 'Health sciences and medical studies', 'science', 681],
            ['nutrition', 'Nutrition', 'Nutrition and dietary studies', 'science', 684],
            
            // Lifestyle categories
            ['how-to', 'How-To Guides', 'Instructional and how-to guides', 'non-fiction', 679]
        ];
        
        foreach ($missingCategories as [$topic_key, $topic_name, $description, $category, $sort_order]) {
            $this->execute("
                INSERT IGNORE INTO gutenberg_topics 
                (topic_key, topic_name, description, category, is_active, sort_order) 
                VALUES ('{$topic_key}', '{$topic_name}', '{$description}', '{$category}', 1, {$sort_order})
            ");
        }
        
        echo "Updating intellectual domain mappings with improved official categories...\n";
        
        // Enhanced mappings using official Gutenberg category IDs
        $enhancedMappings = [
            'Philosophy' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('philosophy', 'religion') ORDER BY topic_key",
                'description' => 'Philosophy and Religion'
            ],
            'Science' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('physics', 'chemistry', 'biology') ORDER BY topic_key",
                'description' => 'Physical and Life Sciences'
            ],
            'Technology' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('engineering', 'technology') ORDER BY topic_key",
                'description' => 'Engineering and Technology'
            ],
            'Literature' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('classics', 'novels', 'american-literature') ORDER BY topic_key",
                'description' => 'Classic and Modern Literature'
            ],
            'History' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('history-ancient', 'history-modern', 'archaeology') ORDER BY topic_key",
                'description' => 'Historical Studies'
            ],
            'Art & Culture' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('art', 'music', 'essays') ORDER BY topic_key",
                'description' => 'Arts and Cultural Studies'
            ],
            'Psychology' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('psychology', 'biographies') ORDER BY topic_key",
                'description' => 'Psychology and Biography'
            ],
            'Politics' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('politics', 'law') ORDER BY topic_key",
                'description' => 'Political Science and Law'
            ],
            'Economics' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('economics', 'business') ORDER BY topic_key",
                'description' => 'Economics and Business'
            ],
            'Health & Medicine' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('health', 'nutrition') ORDER BY topic_key",
                'description' => 'Health and Medical Sciences'
            ],
            'Education' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('education', 'reference') ORDER BY topic_key",
                'description' => 'Education and Reference'
            ],
            'Environment' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('environmental-issues', 'nature') ORDER BY topic_key",
                'description' => 'Environmental Studies'
            ],
            'Mathematics' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('mathematics', 'physics') ORDER BY topic_key",
                'description' => 'Mathematics and Physics'
            ],
            'Business' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('business', 'economics') ORDER BY topic_key",
                'description' => 'Business and Economics'
            ],
            'Law' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('law', 'politics') ORDER BY topic_key",
                'description' => 'Law and Political Science'
            ],
            'Self-Improvement' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('psychology', 'how-to') ORDER BY topic_key",
                'description' => 'Psychology and Self-Help'
            ],
            'Parenting' => [
                'query' => "SELECT id FROM gutenberg_topics WHERE topic_key IN ('family', 'children') ORDER BY topic_key",
                'description' => 'Family and Children'
            ]
        ];
        
        // Apply the enhanced mappings
        foreach ($enhancedMappings as $domainName => $mapping) {
            // Get the topic IDs using the query
            $topicIds = [];
            $result = $this->query($mapping['query']);
            foreach ($result as $row) {
                $topicIds[] = $row['id'];
            }
            
            if (!empty($topicIds)) {
                $topicIdsJson = json_encode($topicIds);
                $this->execute("
                    UPDATE default_intellectual_domains 
                    SET gutenberg_topic_ids = '{$topicIdsJson}' 
                    WHERE domain_name = '{$domainName}'
                ");
                echo "  Updated {$domainName}: " . implode(', ', $topicIds) . " ({$mapping['description']})\n";
            } else {
                echo "  Warning: No topics found for {$domainName}\n";
            }
        }
        
        echo "Enhanced Gutenberg categories migration completed!\n";
    }

    public function down(): void
    {
        echo "Removing enhanced Gutenberg categories...\n";
        
        // Remove the categories we added
        $categoriesToRemove = [
            'novels', 'biographies', 'american-literature', 'british-literature', 'short-stories', 'mythology',
            'physics', 'chemistry', 'biology', 'engineering', 'research-methods', 'environmental-issues',
            'history-ancient', 'history-modern', 'history-american', 'history-british', 'history-european',
            'history-medieval', 'history-warfare', 'archaeology', 'business', 'gender-studies', 'family',
            'architecture', 'journalism', 'language', 'essays', 'health', 'nutrition', 'how-to'
        ];
        
        $categoriesStr = "'" . implode("', '", $categoriesToRemove) . "'";
        $this->execute("DELETE FROM gutenberg_topics WHERE topic_key IN ({$categoriesStr})");
        
        // Revert to simple mappings (this will be handled by the previous migration if rolled back)
        echo "Reverted enhanced Gutenberg categories.\n";
    }
}
