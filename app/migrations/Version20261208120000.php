<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajout d'index sur les colonnes utilisées dans les jointures et le tri du carrousel.
 * Sans index, PostgreSQL doit parcourir toute la table (Seq Scan) à chaque recherche.
 */
final class Version20261208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index sur modeles_files(modeles_id, directus_files_id) et galaxy(status, sort) pour la page /carousel';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id, directus_files_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_status_sort ON galaxy (status, sort)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON galaxy (modele)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_status_sort');
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_modele');
    }
}
