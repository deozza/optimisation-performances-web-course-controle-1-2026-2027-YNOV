<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Indexes the columns used to join galaxy -> modeles_files -> directus_files.
 * Without them PostgreSQL has to scan the whole modeles_files table for every galaxy.
 */
final class Version20261207190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add indexes on the carousel join columns (galaxy.modele, modeles_files.modeles_id, modeles_files.directus_files_id)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON galaxy (modele)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_modele');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
    }
}
