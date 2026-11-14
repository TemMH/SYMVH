<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261112000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add moderator role and reversible content moderation'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD is_moderator BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql('ALTER TABLE video ADD moderated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE video_comment ADD moderated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        foreach (['video_report', 'comment_report'] as $table) {
            $this->addSql("ALTER TABLE $table ADD status VARCHAR(16) DEFAULT 'pending' NOT NULL");
            $this->addSql("ALTER TABLE $table ADD reviewed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL");
            $this->addSql("ALTER TABLE $table ADD reviewed_by INT DEFAULT NULL REFERENCES app_user(id) ON DELETE SET NULL");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['video_report', 'comment_report'] as $table) {
            $this->addSql("ALTER TABLE $table DROP reviewed_by, DROP reviewed_at, DROP status");
        }
        $this->addSql('ALTER TABLE video_comment DROP moderated_at');
        $this->addSql('ALTER TABLE video DROP moderated_at');
        $this->addSql('ALTER TABLE app_user DROP is_moderator');
    }
}
