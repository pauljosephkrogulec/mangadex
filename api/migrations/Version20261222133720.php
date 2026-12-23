<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222133720 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Envois de fichiers pour un chapitre (#44)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chapter_upload (status VARCHAR(16) NOT NULL, files JSONB NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, id UUID NOT NULL, chapter_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_4CE30194579F4768 ON chapter_upload (chapter_id)');
        $this->addSql('ALTER TABLE chapter_upload ADD CONSTRAINT FK_4CE30194579F4768 FOREIGN KEY (chapter_id) REFERENCES chapter (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chapter_upload DROP CONSTRAINT FK_4CE30194579F4768');
        $this->addSql('DROP TABLE chapter_upload');
    }
}
