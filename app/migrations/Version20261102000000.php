<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261102000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add email verification state'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD is_verified BOOLEAN DEFAULT FALSE NOT NULL');
        $this->addSql('ALTER TABLE app_user ADD verification_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD verification_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9282BDDD4 ON app_user (verification_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_88BDF3E9282BDDD4');
        $this->addSql('ALTER TABLE app_user DROP is_verified');
        $this->addSql('ALTER TABLE app_user DROP verification_token_hash');
        $this->addSql('ALTER TABLE app_user DROP verification_expires_at');
    }
}
