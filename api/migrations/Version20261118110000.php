<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261118110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ton des articles (négatif, neutre, positif) ; les articles existants repassent par app:articles:enrich';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE articles ADD tone VARCHAR(8) DEFAULT NULL');
        $this->addSql('ALTER TABLE articles ADD tone_score DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('CREATE INDEX articles_tone_idx ON articles (tone)');
        // Reprise : relancer « php bin/console app:articles:enrich » pour calculer le ton de l'existant.
        $this->addSql('UPDATE articles SET enriched = false');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX articles_tone_idx');
        $this->addSql('ALTER TABLE articles DROP tone, DROP tone_score');
    }
}
