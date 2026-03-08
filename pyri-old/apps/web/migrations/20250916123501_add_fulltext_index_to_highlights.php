<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddFulltextIndexToHighlights extends AbstractMigration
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
        $this->execute("ALTER TABLE highlights ADD FULLTEXT INDEX ft_selected_text (selected_text)");
    }

    public function down(): void
    {
        $this->execute("ALTER TABLE highlights DROP INDEX ft_selected_text");
    }
}
