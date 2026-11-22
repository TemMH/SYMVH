<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261119000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Invalidate cached catalog membership atomically with video changes'; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE catalog_cache_revision (id SMALLINT PRIMARY KEY CHECK (id = 1), revision BIGINT NOT NULL)');
        $this->addSql('INSERT INTO catalog_cache_revision VALUES (1, 1)');
        $this->addSql(<<<'SQL'
            CREATE FUNCTION bump_catalog_cache_revision() RETURNS trigger AS $$
            BEGIN
                UPDATE catalog_cache_revision SET revision = revision + 1 WHERE id = 1;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        $this->addSql('CREATE TRIGGER catalog_cache_changed AFTER INSERT OR DELETE OR UPDATE OF is_public, status, moderated_at, category, owner_id ON video FOR EACH STATEMENT EXECUTE FUNCTION bump_catalog_cache_revision()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER catalog_cache_changed ON video');
        $this->addSql('DROP FUNCTION bump_catalog_cache_revision()');
        $this->addSql('DROP TABLE catalog_cache_revision');
    }
}
