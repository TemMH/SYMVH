<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261103000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add password reset token and expiration'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD password_reset_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD password_reset_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_USER_RESET_TOKEN ON app_user (password_reset_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_USER_RESET_TOKEN');
        $this->addSql('ALTER TABLE app_user DROP password_reset_token_hash');
        $this->addSql('ALTER TABLE app_user DROP password_reset_expires_at');
    }
}
