<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261208095530 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout d\'un index sur modeles_files.modeles_id (recherche des fichiers d\'un modèle sur /carousel)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE INDEX idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX idx_modeles_files_modeles_id');
    }
}
