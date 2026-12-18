<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261218153059 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Table user (username et email uniques, compte non vérifié par défaut)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE "user" (username VARCHAR(30) NOT NULL, email VARCHAR(180) NOT NULL, roles JSONB DEFAULT \'[]\' NOT NULL, password VARCHAR(255) NOT NULL, verified BOOLEAN DEFAULT false NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX user_username_uniq ON "user" (username)');
        $this->addSql('CREATE UNIQUE INDEX user_email_uniq ON "user" (email)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE "user"');
    }
}
