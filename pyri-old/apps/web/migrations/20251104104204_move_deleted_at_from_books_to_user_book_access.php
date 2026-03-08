<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class MoveDeletedAtFromBooksToUserBookAccess extends AbstractMigration
{
    /**
     * Migrate deleted_at column from books table to user_book_access table.
     *
     * This migration moves the soft delete functionality from the book level
     * to the user access level, allowing per-user deletion instead of
     * system-wide deletion.
     */
    public function up(): void
    {
        // Add deleted_at column to user_book_access table
        $userBookAccessTable = $this->table('user_book_access');
        $userBookAccessTable
            ->addColumn('deleted_at', 'timestamp', [
                'null' => true,
                'default' => null,
                'after' => 'created_at'
            ])
            ->addIndex(['deleted_at'], ['name' => 'idx_deleted_at'])
            ->update();

        // Migrate existing deleted_at data from books to user_book_access
        // For each deleted book, mark it as deleted for all users who have access
        $this->execute("
            UPDATE user_book_access uba
            INNER JOIN books b ON uba.book_id = b.id
            SET uba.deleted_at = b.deleted_at
            WHERE b.deleted_at IS NOT NULL
        ");

        // Remove deleted_at column from books table
        $booksTable = $this->table('books');
        $booksTable
            ->removeIndex(['deleted_at'])
            ->removeColumn('deleted_at')
            ->update();
    }

    /**
     * Reverse the migration by moving deleted_at back to books table.
     */
    public function down(): void
    {
        // Add deleted_at column back to books table
        $booksTable = $this->table('books');
        $booksTable
            ->addColumn('deleted_at', 'timestamp', [
                'null' => true,
                'default' => null,
                'after' => 'updated_at'
            ])
            ->addIndex(['deleted_at'], ['name' => 'deleted_at'])
            ->update();

        // Migrate deleted_at data back from user_book_access to books
        // If ANY user has the book marked as deleted, mark the book as deleted
        $this->execute("
            UPDATE books b
            INNER JOIN (
                SELECT book_id, MIN(deleted_at) as earliest_deletion
                FROM user_book_access
                WHERE deleted_at IS NOT NULL
                GROUP BY book_id
            ) uba ON b.id = uba.book_id
            SET b.deleted_at = uba.earliest_deletion
        ");

        // Remove deleted_at column from user_book_access table
        $userBookAccessTable = $this->table('user_book_access');
        $userBookAccessTable
            ->removeIndex(['deleted_at'])
            ->removeColumn('deleted_at')
            ->update();
    }
}
