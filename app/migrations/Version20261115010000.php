<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261115010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add user preferences for notification delivery channels'; }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notification_preferences (user_id INT PRIMARY KEY REFERENCES app_user(id) ON DELETE CASCADE, email_enabled BOOLEAN DEFAULT TRUE NOT NULL, in_app_enabled BOOLEAN DEFAULT TRUE NOT NULL)');
        $this->addSql('ALTER TABLE user_notification ADD in_app_enabled BOOLEAN DEFAULT TRUE NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_notification DROP in_app_enabled');
        $this->addSql('DROP TABLE notification_preferences');
    }
}
