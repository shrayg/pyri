<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class IncreaseBookTitleLength extends AbstractMigration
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
        // Simply modify the column - MySQL will handle the index automatically
        $this->execute("ALTER TABLE books MODIFY COLUMN title VARCHAR(500) NOT NULL");
    }

    public function down(): void
    {
        // Revert back to original size
        $this->execute("ALTER TABLE books MODIFY COLUMN title VARCHAR(255) NOT NULL");
    }
}
