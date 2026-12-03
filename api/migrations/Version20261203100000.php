<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Synthèses IA : faits recoupés, notes de veille, abonnements aux notes ; radar des rumeurs (personnes distinctes, langue, publication)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE story_summaries (story_key INT NOT NULL, article_ids TEXT NOT NULL, sources_count INT NOT NULL, lang VARCHAR(8) NOT NULL, text TEXT NOT NULL, model VARCHAR(120) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(story_key))');
        $this->addSql('CREATE TABLE veille_notes (id SERIAL NOT NULL, scope VARCHAR(16) NOT NULL, days INT NOT NULL, lang VARCHAR(8) NOT NULL, text TEXT NOT NULL, article_ids TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX veille_notes_scope_idx ON veille_notes (scope, created_at)');
        $this->addSql('CREATE TABLE note_subscriptions (id SERIAL NOT NULL, channel VARCHAR(16) NOT NULL, target VARCHAR(191) NOT NULL, scope VARCHAR(16) NOT NULL, lang VARCHAR(8) NOT NULL, last_sent_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX note_subscriptions_uidx ON note_subscriptions (channel, target, scope)');
        $this->addSql('ALTER TABLE check_requests ADD chat_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE check_requests ADD lang VARCHAR(8) DEFAULT NULL');
        $this->addSql('ALTER TABLE check_requests ADD coverage VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE TABLE published_rumours (id SERIAL NOT NULL, question TEXT NOT NULL, note TEXT DEFAULT NULL, coverage VARCHAR(32) NOT NULL, article_ids TEXT NOT NULL, asked_by INT NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE published_rumours');
        $this->addSql('ALTER TABLE check_requests DROP chat_hash, DROP lang, DROP coverage');
        $this->addSql('DROP TABLE note_subscriptions');
        $this->addSql('DROP TABLE veille_notes');
        $this->addSql('DROP TABLE story_summaries');
    }
}
