<?php

use Phinx\Migration\AbstractMigration;

class InitialData extends AbstractMigration
{
    public function up()
    {
        // Note: This migration is now handled by the Docker entrypoint script
        // using PHP's mysqli for better handling of complex multiline SQL statements.
        // The data loading is done during container startup to ensure proper initialization.
        
        echo "Data migration is handled by Docker entrypoint script\n";
    }

    public function down()
    {
        // Clear initial data (but keep structure)
        $this->execute("DELETE FROM cognitive_preference_flags");
        $this->execute("DELETE FROM locations");
        $this->execute("DELETE FROM reminder_frequencies");
        $this->execute("DELETE FROM prompt_frequencies");
        $this->execute("DELETE FROM insight_frequencies");
        $this->execute("DELETE FROM connection_thresholds");
        $this->execute("DELETE FROM week_days_flags");
        $this->execute("DELETE FROM user_roles");
        $this->execute("DELETE FROM genres");
    }
}