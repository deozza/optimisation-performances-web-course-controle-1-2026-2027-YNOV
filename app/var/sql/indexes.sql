-- Même contenu que la migration Version20261208120000, à exécuter avec psql
-- si la base a été importée depuis var/db.sql sans passer par les migrations :
-- psql postgres://postgres:password@localhost/guitareboissieres -f app/var/sql/indexes.sql
CREATE INDEX IF NOT EXISTS idx_modeles_files_modeles_id ON modeles_files (modeles_id, directus_files_id);
CREATE INDEX IF NOT EXISTS idx_modeles_files_directus_files_id ON modeles_files (directus_files_id);
CREATE INDEX IF NOT EXISTS idx_galaxy_status_sort ON galaxy (status, sort);
CREATE INDEX IF NOT EXISTS idx_galaxy_modele ON galaxy (modele);
