<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Performance : index sur la clé de jointure modeles_files.modeles_id,
 * utilisée à chaque affichage de /carousel pour retrouver les images d'un modèle.
 */
final class Version20261208000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajoute un index sur modeles_files.modeles_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
    }
}
