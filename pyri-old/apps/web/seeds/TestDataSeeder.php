<?php

use Phinx\Seed\AbstractSeed;

class TestDataSeeder extends AbstractSeed
{
    public function run(): void
    {
        // Only run in development environment
        if (getenv('APP_ENV') !== 'development') {
            return;
        }
        
        // Read the test data file and execute it
        $testDataFile = __DIR__ . '/../config/db-test-data.sql';
        if (!file_exists($testDataFile)) {
            $this->output->writeln("Test data file not found: $testDataFile");
            return;
        }
        
        $sql = file_get_contents($testDataFile);
        
        // Remove the USE statement as Phinx handles database connection
        $sql = preg_replace('/^USE.*;$/m', '', $sql);
        
        // Split by semicolon and execute each statement
        $statements = array_filter(array_map('trim', explode(';', $sql)));
        
        foreach ($statements as $statement) {
            if (!empty($statement) && !preg_match('/^\s*--/', $statement)) {
                $this->execute($statement);
            }
        }
        
        $this->output->writeln("Test data seeded successfully");
    }
}