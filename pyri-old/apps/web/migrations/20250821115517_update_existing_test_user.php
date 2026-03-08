<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class UpdateExistingTestUser extends AbstractMigration
{
    /**
     * Update existing user ID 1 to be the test user in development/test environments
     */
    public function up(): void
    {
        // Only run in development/test environments
        if (getenv('APP_ENV') === 'production') {
            $this->output->writeln('Skipping test user setup in production environment');
            return;
        }

        // Update existing user ID 1 to be the test user
        $this->execute("
            UPDATE users 
            SET 
                email = 'puppeteer@test.local',
                cognito_sub = 'test-sub-12345',
                first_name = 'Puppeteer',
                last_name = 'Test User',
                status = 'active',
                updated_at = NOW()
            WHERE id = 1
        ");

        $this->output->writeln('Updated user ID 1 as test user');
    }

    /**
     * Rollback test user changes
     */
    public function down(): void
    {
        // Reset user 1 to non-test state
        $this->execute("
            UPDATE users 
            SET 
                cognito_sub = NULL,
                updated_at = NOW()
            WHERE id = 1 AND cognito_sub = 'test-sub-12345'
        ");

        $this->output->writeln('Reverted test user changes for user ID 1');
    }
}
