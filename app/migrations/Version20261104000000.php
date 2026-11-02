<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104000000 extends AbstractMigration
{
    public function getDescription(): string { return 'Add public user profile fields'; }
    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD display_name VARCHAR(80) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD bio TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD avatar_filename VARCHAR(40) DEFAULT NULL');
    }
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP display_name');
        $this->addSql('ALTER TABLE app_user DROP bio');
        $this->addSql('ALTER TABLE app_user DROP avatar_filename');
    }
}
