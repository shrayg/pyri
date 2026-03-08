<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddIsCommonToIntellectualDomains extends AbstractMigration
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
        $table = $this->table('default_intellectual_domains');
        $table->addColumn('is_common', 'boolean', [
            'default' => false,
            'after' => 'sort_order',
            'comment' => 'Whether this domain is a commonly selected one to show as tags'
        ])
        ->addIndex(['is_common'])
        ->update();
        
        // Set common domains based on the static model mockup
        $commonDomains = [
            'Philosophy',
            'Psychology', 
            'Literature',
            'Technology',
            'Science',
            'History',
            'Education'
        ];
        
        $this->execute("UPDATE default_intellectual_domains SET is_common = 1 WHERE domain_name IN ('" . implode("','", $commonDomains) . "')");
        
        // Also add Self-Improvement and Parenting as they are in the mockup but not in current data
        $this->execute("
            INSERT IGNORE INTO default_intellectual_domains (domain_name, domain_icon, description, is_active, sort_order, is_common, gutenberg_topic_ids)
            VALUES 
            ('Self-Improvement', 'ti-plant-2', 'Personal development and growth', 1, 16, 1, '[56]'),
            ('Parenting', 'ti-user-heart', 'Parenting and child development', 1, 17, 1, '[56]')
        ");
    }
}
