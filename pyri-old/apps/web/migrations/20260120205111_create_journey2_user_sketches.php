<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateJourney2UserSketches extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('user_sketches', ['id' => false, 'primary_key' => 'id']);
        $table
            ->addColumn('id', 'string', ['limit' => 36, 'null' => false])
            ->addColumn('user_id', 'integer', ['null' => false])
            ->addColumn('areas', 'json', ['null' => false])
            ->addColumn('patterns', 'json', ['null' => false])
            ->addColumn('active_objectives', 'json', ['null' => false])
            ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP'])
            ->addColumn('updated_at', 'timestamp', [
                'default' => 'CURRENT_TIMESTAMP',
                'update' => 'CURRENT_TIMESTAMP'
            ])
            ->addIndex(['user_id'], ['unique' => true, 'name' => 'idx_user_sketch_user'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE'])
            ->create();
    }
}
