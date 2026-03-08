<?php

use Phinx\Migration\AbstractMigration;

class InitialDatabaseStructure extends AbstractMigration
{
    public function up()
    {
        // Read the DDL file and execute it
        $ddlFile = __DIR__ . '/../config/db-ddl.sql';
        if (!file_exists($ddlFile)) {
            throw new Exception("DDL file not found: $ddlFile");
        }
        
        $sql = file_get_contents($ddlFile);
        
        // Remove the CREATE DATABASE and USE statements as Phinx handles database connection
        $sql = preg_replace('/^CREATE DATABASE IF NOT EXISTS.*?;/m', '', $sql);
        $sql = preg_replace('/^USE.*?;/m', '', $sql);
        
        // Remove comments but preserve structure
        $sql = preg_replace('/^--.*$/m', '', $sql);
        
        // Split by semicolon and filter out empty statements
        $statements = preg_split('/;\s*\n/', $sql);
        $statements = array_filter(array_map('trim', $statements));
        
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if (empty($statement)) {
                continue;
            }
            
            // Skip INSERT statements - they belong in the data migration
            if (preg_match('/^\s*INSERT\s+INTO/i', $statement)) {
                continue;
            }
            
            // Only execute CREATE TABLE statements in this migration
            if (preg_match('/^\s*CREATE\s+TABLE/i', $statement)) {
                // Add semicolon back if not present
                if (!preg_match('/;\s*$/', $statement)) {
                    $statement .= ';';
                }
                $this->execute($statement);
            }
        }
    }

    public function down()
    {
        // Drop all tables in reverse dependency order
        $tables = [
            'user_activity_log',
            'user_book_access',
            'book_tags',
            'user_book_preferences',
            'user_reading_progress',
            'user_chapter_progress',
            'user_profiles',
            'user_cognitive_preferences',
            'books',
            'users',
            'genres',
            'user_roles',
            'cognitive_preference_flags',
            'locations',
            'reminder_frequencies',
            'prompt_frequencies',
            'insight_frequencies',
            'connection_thresholds',
            'week_days_flags',
            'early_access'
        ];
        
        foreach ($tables as $table) {
            $this->execute("DROP TABLE IF EXISTS $table");
        }
    }
}