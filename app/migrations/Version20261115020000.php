<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261115020000 extends AbstractMigration
{
    public function getDescription(): string { return 'Track durable search index updates for videos and creators'; }
    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE search_outbox (kind VARCHAR(16) NOT NULL, entity_id INT NOT NULL, PRIMARY KEY (kind, entity_id))");
        $this->addSql(<<<'SQL'
            CREATE FUNCTION enqueue_search_update() RETURNS trigger AS $$
            DECLARE target_id INT;
            BEGIN
                IF TG_OP = 'DELETE' THEN target_id := OLD.id; ELSE target_id := NEW.id; END IF;
                INSERT INTO search_outbox (kind, entity_id) VALUES (TG_ARGV[0], target_id) ON CONFLICT (kind, entity_id) DO UPDATE SET entity_id = EXCLUDED.entity_id;
                IF TG_ARGV[0] = 'creator' THEN
                    INSERT INTO search_outbox (kind, entity_id) SELECT 'video', id FROM video WHERE owner_id = target_id ON CONFLICT (kind, entity_id) DO UPDATE SET entity_id = EXCLUDED.entity_id;
                END IF;
                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql
            SQL);
        $this->addSql("CREATE TRIGGER video_search_update AFTER INSERT OR DELETE OR UPDATE OF title, description, category, is_public, status, moderated_at, owner_id ON video FOR EACH ROW EXECUTE FUNCTION enqueue_search_update('video')");
        $this->addSql("CREATE TRIGGER creator_search_update AFTER INSERT OR DELETE OR UPDATE OF display_name ON app_user FOR EACH ROW EXECUTE FUNCTION enqueue_search_update('creator')");
        $this->addSql("INSERT INTO search_outbox SELECT 'video', id FROM video");
        $this->addSql("INSERT INTO search_outbox SELECT 'creator', id FROM app_user");
    }
    public function down(Schema $schema): void
    {
        $this->addSql('DROP TRIGGER video_search_update ON video');
        $this->addSql('DROP TRIGGER creator_search_update ON app_user');
        $this->addSql('DROP FUNCTION enqueue_search_update()');
        $this->addSql('DROP TABLE search_outbox');
    }
}
