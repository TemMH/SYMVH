<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261108000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add profile cover image';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD cover_filename VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP cover_filename');
    }
}
