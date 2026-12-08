<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20251208120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add indexes used by the /carousel join query';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON public.galaxy USING btree (modele)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_galaxy_sort ON public.galaxy USING btree (sort)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON public.modeles_files USING btree (modeles_id)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON public.modeles_files USING btree (directus_files_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_modele');
        $this->addSql('DROP INDEX IF EXISTS idx_galaxy_sort');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_modeles_id');
        $this->addSql('DROP INDEX IF EXISTS idx_modeles_files_directus_files_id');
    }
}
