<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261112180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CQRS schema: articles, check_requests, crawl_jobs, users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE articles (id SERIAL NOT NULL, title TEXT NOT NULL, content TEXT NOT NULL, source_id VARCHAR(191) DEFAULT NULL, link TEXT DEFAULT NULL, hash VARCHAR(64) DEFAULT NULL, categories TEXT DEFAULT NULL, image TEXT DEFAULT NULL, published_at VARCHAR(64) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX articles_link_uidx ON articles (link)');
        $this->addSql('CREATE UNIQUE INDEX articles_hash_uidx ON articles (hash)');

        $this->addSql('CREATE TABLE check_requests (id SERIAL NOT NULL, query TEXT NOT NULL, channel VARCHAR(32) NOT NULL, status VARCHAR(32) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');

        $this->addSql('CREATE TABLE crawl_jobs (id SERIAL NOT NULL, status VARCHAR(32) NOT NULL, limit_value INT NOT NULL, saved INT NOT NULL, skipped INT NOT NULL, note TEXT DEFAULT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ended_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY(id))');

        $this->addSql('CREATE TABLE users (id SERIAL NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles TEXT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX users_email_uidx ON users (email)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE articles');
        $this->addSql('DROP TABLE check_requests');
        $this->addSql('DROP TABLE crawl_jobs');
        $this->addSql('DROP TABLE users');
    }
}
