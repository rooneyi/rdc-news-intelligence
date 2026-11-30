<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Embeddings dans PostgreSQL (pgvector). Image Docker : pgvector/pgvector:pg16.
 * 384 dimensions = paraphrase-multilingual-MiniLM-L12-v2 (service ML).
 */
final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Vecteurs des articles (pgvector, index HNSW cosinus)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS vector');
        $this->addSql('CREATE TABLE article_embeddings (article_id INT NOT NULL, model VARCHAR(120) NOT NULL, embedding vector(384) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(article_id))');
        $this->addSql('ALTER TABLE article_embeddings ADD CONSTRAINT article_embeddings_article_fk FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX article_embeddings_hnsw_idx ON article_embeddings USING hnsw (embedding vector_cosine_ops)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE article_embeddings');
    }
}
