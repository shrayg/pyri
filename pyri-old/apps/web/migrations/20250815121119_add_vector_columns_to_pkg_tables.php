<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddVectorColumnsToPkgTables extends AbstractMigration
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
    public function change(): void
    {
        // Add vector columns to pkg_knowledge_nodes
        $nodesTable = $this->table('pkg_knowledge_nodes');
        $nodesTable->addColumn('concept_embedding', 'json', [
                'null' => true,
                'comment' => 'OpenAI text-embedding-3-small vector (1536 dimensions) for semantic similarity'
            ])
            ->addColumn('embedding_hash', 'string', [
                'limit' => 64,
                'null' => true,
                'comment' => 'SHA256 hash of the embedding for duplicate detection'
            ])
            ->addColumn('embedding_model', 'string', [
                'limit' => 100,
                'null' => true,
                'default' => 'text-embedding-3-small',
                'comment' => 'Model used to generate the embedding'
            ])
            ->addColumn('embedding_created_at', 'timestamp', [
                'null' => true,
                'comment' => 'When the embedding was generated'
            ])
            ->addIndex(['embedding_hash'], ['unique' => false])
            ->addIndex(['embedding_model'])
            ->update();

        // Add vector columns to pkg_knowledge_evidence for evidence-specific embeddings
        $evidenceTable = $this->table('pkg_knowledge_evidence');
        $evidenceTable->addColumn('evidence_embedding', 'json', [
                'null' => true,
                'comment' => 'OpenAI embedding for the evidence text content'
            ])
            ->addColumn('evidence_embedding_hash', 'string', [
                'limit' => 64,
                'null' => true,
                'comment' => 'SHA256 hash of the evidence embedding'
            ])
            ->addIndex(['evidence_embedding_hash'], ['unique' => false])
            ->update();
    }
}
