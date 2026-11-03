<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261107000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create author subscriptions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE author_subscription (
              subscriber_id INT NOT NULL,
              author_id INT NOT NULL,
              CONSTRAINT author_subscription_not_self CHECK (subscriber_id <> author_id),
              PRIMARY KEY (subscriber_id, author_id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_FD446CBE7808B1AD ON author_subscription (subscriber_id)');
        $this->addSql('CREATE INDEX IDX_FD446CBEF675F31B ON author_subscription (author_id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              author_subscription
            ADD
              CONSTRAINT FK_FD446CBE7808B1AD FOREIGN KEY (subscriber_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              author_subscription
            ADD
              CONSTRAINT FK_FD446CBEF675F31B FOREIGN KEY (author_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE author_subscription DROP CONSTRAINT FK_FD446CBE7808B1AD');
        $this->addSql('ALTER TABLE author_subscription DROP CONSTRAINT FK_FD446CBEF675F31B');
        $this->addSql('DROP TABLE author_subscription');
    }
}
