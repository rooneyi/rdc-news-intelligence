<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Retour des usagers sur les réponses du bot (utile : oui / non). */
final class Version20261203190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'check_requests : helpful, feedback_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE check_requests ADD COLUMN IF NOT EXISTS helpful BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE check_requests ADD COLUMN IF NOT EXISTS feedback_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE check_requests DROP COLUMN IF EXISTS helpful');
        $this->addSql('ALTER TABLE check_requests DROP COLUMN IF EXISTS feedback_at');
    }
}
