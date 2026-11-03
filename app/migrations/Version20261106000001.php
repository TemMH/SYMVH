<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261106000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add video description and category';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE video ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE video ADD category VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE video DROP description');
        $this->addSql('ALTER TABLE video DROP category');
    }
}
