<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute des index sur les colonnes utilisées pour retrouver les images d'une galaxie.
 * Sans index, PostgreSQL lit la table entière (Seq Scan) à chaque recherche.
 */
final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index sur modeles_files.modeles_id, modeles_files.directus_files_id et galaxy.modele';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
        $this->addSql('CREATE INDEX idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
        $this->addSql('CREATE INDEX idx_galaxy_modele ON galaxy (modele)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX idx_modeles_files_directus_files_id');
        $this->addSql('DROP INDEX idx_galaxy_modele');
    }
}
