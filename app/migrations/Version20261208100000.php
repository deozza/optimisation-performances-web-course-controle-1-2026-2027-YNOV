<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index sur modeles_files.modeles_id (jointure du carousel)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_modeles_files_modeles_id');
    }
}
