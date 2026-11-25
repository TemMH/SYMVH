<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store measured duration and optional Shorts feed visibility';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE video ADD duration_milliseconds INT DEFAULT NULL, ADD show_in_shorts BOOLEAN DEFAULT false NOT NULL');
        $this->addSql("CREATE INDEX idx_video_public_shorts ON video (id DESC) WHERE show_in_shorts AND is_public AND status = 'ready' AND moderated_at IS NULL");
        $this->addSql('DROP TRIGGER catalog_cache_changed ON video');
        $this->addSql('CREATE TRIGGER catalog_cache_changed AFTER INSERT OR DELETE OR UPDATE OF is_public, status, moderated_at, category, owner_id, show_in_shorts ON video FOR EACH STATEMENT EXECUTE FUNCTION bump_catalog_cache_revision()');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER catalog_cache_changed ON video');
        $this->addSql('CREATE TRIGGER catalog_cache_changed AFTER INSERT OR DELETE OR UPDATE OF is_public, status, moderated_at, category, owner_id ON video FOR EACH STATEMENT EXECUTE FUNCTION bump_catalog_cache_revision()');
        $this->addSql('DROP INDEX idx_video_public_shorts');
        $this->addSql('ALTER TABLE video DROP duration_milliseconds, DROP show_in_shorts');
    }
}
