<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Propriétaire des séries et des chapitres (null pour les contenus existants)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chapter ADD owner_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE chapter ADD CONSTRAINT FK_F981B52E7E3C61F9 FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_F981B52E7E3C61F9 ON chapter (owner_id)');
        $this->addSql('ALTER TABLE series ADD owner_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE series ADD CONSTRAINT FK_3A10012D7E3C61F9 FOREIGN KEY (owner_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_3A10012D7E3C61F9 ON series (owner_id)');
    }

    public function down(Schema $schema): void
    {
        // PostgreSQL supprime avec la colonne sa clé étrangère et son index.
        $this->addSql('ALTER TABLE chapter DROP owner_id');
        $this->addSql('ALTER TABLE series DROP owner_id');
    }
}
