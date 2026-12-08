<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Performance: index the foreign-key-like columns used by the carousel joins
 * (without them PostgreSQL has to scan the whole modeles_files table for each
 * model) and the column used to sort the galaxies.
 */
final class Version20261208100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add indexes used by the /carousel page (modeles_files.modeles_id, modeles_files.directus_files_id, galaxy.sort)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_sort ON galaxy (sort)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_sort');
    }
}
