<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261104000001 extends AbstractMigration
{
    public function getDescription(): string { return 'Align the password reset index name with Doctrine mapping'; }
    public function up(Schema $schema): void { $this->addSql('ALTER INDEX uniq_user_reset_token RENAME TO UNIQ_88BDF3E9FBE5498'); }
    public function down(Schema $schema): void { $this->addSql('ALTER INDEX UNIQ_88BDF3E9FBE5498 RENAME TO uniq_user_reset_token'); }
}
