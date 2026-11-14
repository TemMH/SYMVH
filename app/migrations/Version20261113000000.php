<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261113000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add report categories and optional video timestamps'; }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE video_report ADD category VARCHAR(32) DEFAULT 'other' NOT NULL, ADD timestamp_seconds INT DEFAULT NULL");
        $this->addSql("ALTER TABLE comment_report ADD category VARCHAR(32) DEFAULT 'other' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE video_report DROP category, DROP timestamp_seconds');
        $this->addSql('ALTER TABLE comment_report DROP category');
    }
}
