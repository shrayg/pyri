<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddCognitoSubToUsers extends AbstractMigration
{
    /**
     * Add cognito_sub column to users table for AWS Cognito integration
     */
    public function up(): void
    {
        $table = $this->table('users');
        
        // Add cognito_sub column if it doesn't exist
        if (!$table->hasColumn('cognito_sub')) {
            $table->addColumn('cognito_sub', 'string', [
                'limit' => 255,
                'null' => true,
                'comment' => 'AWS Cognito User Pool sub (UUID)',
                'after' => 'email'
            ])
            ->addIndex(['cognito_sub'], ['unique' => true, 'name' => 'idx_users_cognito_sub'])
            ->update();
        }
    }
    
    /**
     * Remove cognito_sub column from users table
     */
    public function down(): void
    {
        $table = $this->table('users');
        
        // Remove cognito_sub column if it exists
        if ($table->hasColumn('cognito_sub')) {
            $table->removeColumn('cognito_sub')
                  ->update();
        }
    }
}
