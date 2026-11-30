<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sessions de connexion par e-mail et mot de passe (jeton stocké haché)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE auth_sessions (id SERIAL NOT NULL, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, last_used_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, ip VARCHAR(45) DEFAULT NULL, user_agent VARCHAR(255) DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX auth_sessions_token_uidx ON auth_sessions (token_hash)');
        $this->addSql('CREATE INDEX auth_sessions_user_idx ON auth_sessions (user_id)');
        $this->addSql('ALTER TABLE auth_sessions ADD CONSTRAINT auth_sessions_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE users ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL');
        $this->addSql('ALTER TABLE users ADD last_login_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE auth_sessions');
        $this->addSql('ALTER TABLE users DROP created_at, DROP last_login_at');
    }
}
