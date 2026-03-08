<?php

use Phinx\Migration\AbstractMigration;

class AddReadingPositionToUserProgress extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Add reading_position and last_position_update columns to user_reading_progress table
     * to enable cross-device synchronization of reading position.
     */
    public function change()
    {
        $table = $this->table('user_reading_progress');
        
        // Add reading_position column to store detailed position data
        $table->addColumn('reading_position', 'json', [
            'null' => true,
            'default' => null,
            'comment' => 'Stores detailed reading position data including chapter, scroll position, and viewport info',
            'after' => 'reading_theme_settings'
        ]);
        
        // Add last_position_update column to track when position was last saved
        $table->addColumn('last_position_update', 'timestamp', [
            'null' => true,
            'default' => null,
            'comment' => 'When reading position was last updated',
            'after' => 'reading_position'
        ]);
        
        $table->update();
    }
}