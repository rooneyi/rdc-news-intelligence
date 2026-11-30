<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'File de collecte : source ciblée et origine (manuelle ou planifiée) des collectes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE crawl_jobs ADD source_id VARCHAR(100) DEFAULT NULL');
        $this->addSql("ALTER TABLE crawl_jobs ADD trigger VARCHAR(16) DEFAULT 'manuel' NOT NULL");
        $this->addSql('CREATE INDEX crawl_jobs_status_idx ON crawl_jobs (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX crawl_jobs_status_idx');
        $this->addSql('ALTER TABLE crawl_jobs DROP source_id, DROP trigger');
    }
}
