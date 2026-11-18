<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261118100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crédibilité des médias (fiabilité, orientation, transparence) évaluée par l’administration';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE source_ratings (source_id VARCHAR(191) NOT NULL, reliability VARCHAR(16) NOT NULL, bias VARCHAR(16) NOT NULL, transparency VARCHAR(16) NOT NULL, note TEXT DEFAULT NULL, rated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(source_id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE source_ratings');
    }
}
