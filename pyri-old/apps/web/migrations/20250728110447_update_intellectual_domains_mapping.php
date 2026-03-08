<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class UpdateIntellectualDomainsMapping extends AbstractMigration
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
        // Modify default_intellectual_domains table
        $table = $this->table('default_intellectual_domains');
        
        // Drop the old gutenberg_search_mapping column
        $table->removeColumn('gutenberg_search_mapping');
        
        // Add new JSON column for multiple topic mappings
        $table->addColumn('gutenberg_topic_ids', 'json', [
            'null' => true,
            'comment' => 'JSON array of Gutenberg topic IDs for this intellectual domain'
        ]);
        
        $table->update();
        
        // Note: The gutenberg_topic_ids will be populated by the data loading script
        // after the gutenberg_topics table is populated with data
    }

    public function down(): void
    {
        // Revert changes - add back the old column and remove the new one
        $table = $this->table('default_intellectual_domains');
        
        // Remove the JSON column
        $table->removeColumn('gutenberg_topic_ids');
        
        // Add back the old column
        $table->addColumn('gutenberg_search_mapping', 'string', [
            'limit' => 100,
            'null' => true,
            'comment' => 'Mapping to Gutenberg search categories'
        ]);
        
        $table->update();
        
        // Restore the old data mappings
        $this->execute("
            UPDATE default_intellectual_domains SET gutenberg_search_mapping = 
            CASE domain_name
                WHEN 'Philosophy' THEN 'philosophy'
                WHEN 'Science' THEN 'science'
                WHEN 'Technology' THEN 'science'
                WHEN 'Literature' THEN 'fiction'
                WHEN 'History' THEN 'history'
                WHEN 'Art & Culture' THEN 'poetry'
                WHEN 'Psychology' THEN 'biography'
                WHEN 'Politics' THEN 'history'
                WHEN 'Economics' THEN 'science'
                WHEN 'Health & Medicine' THEN 'science'
                WHEN 'Education' THEN 'biography'
                WHEN 'Environment' THEN 'science'
                WHEN 'Mathematics' THEN 'science'
                WHEN 'Business' THEN 'biography'
                WHEN 'Law' THEN 'history'
                ELSE NULL
            END
        ");
    }
}
