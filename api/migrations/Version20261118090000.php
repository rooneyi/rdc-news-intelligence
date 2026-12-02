<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recherche plein texte PostgreSQL : français, insensible aux accents, titre pondéré plus fort que le texte.
 * L'index porte sur une expression (fonction IMMUTABLE) : il n'apparaît pas dans le mapping Doctrine,
 * ne pas le supprimer si doctrine:migrations:diff le propose.
 */
final class Version20261118090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recherche plein texte (unaccent + configuration french, index GIN)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS unaccent');
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION rdc_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$
            SQL);
        $this->addSql(<<<'SQL'
            CREATE OR REPLACE FUNCTION rdc_search_document(title text, content text) RETURNS tsvector
            LANGUAGE sql IMMUTABLE PARALLEL SAFE
            AS $$
                SELECT setweight(to_tsvector('french'::regconfig, public.rdc_unaccent(coalesce($1, ''))), 'A')
                    || setweight(to_tsvector('french'::regconfig, public.rdc_unaccent(left(coalesce($2, ''), 20000))), 'B')
            $$
            SQL);
        $this->addSql('CREATE INDEX articles_search_idx ON articles USING GIN (rdc_search_document(title, content))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS articles_search_idx');
        $this->addSql('DROP FUNCTION IF EXISTS rdc_search_document(text, text)');
        $this->addSql('DROP FUNCTION IF EXISTS rdc_unaccent(text)');
    }
}
