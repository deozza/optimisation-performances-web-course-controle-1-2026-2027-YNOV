<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Index sur les colonnes de jointure utilisees par la page /carousel.
 * Sans eux PostgreSQL fait un Seq Scan sur modeles_files a chaque requete.
 */
final class Version20261207100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des index de jointure galaxy.modele, modeles_files.modeles_id et modeles_files.directus_files_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON galaxy (modele)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_status_sort ON galaxy (status, sort)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_modele');
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_status_sort');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
    }
}
