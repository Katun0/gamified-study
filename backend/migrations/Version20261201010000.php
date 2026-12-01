<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201010000 extends AbstractMigration
{
    public function getDescription(): string { return 'Solicitações e amizades entre usuários'; }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE friendships (
    user_low_id INT NOT NULL REFERENCES "user" (id) ON DELETE CASCADE,
    user_high_id INT NOT NULL REFERENCES "user" (id) ON DELETE CASCADE,
    requester_id INT NOT NULL REFERENCES "user" (id) ON DELETE CASCADE,
    status VARCHAR(10) NOT NULL,
    created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    PRIMARY KEY (user_low_id, user_high_id),
    CHECK (user_low_id < user_high_id),
    CHECK (requester_id IN (user_low_id, user_high_id)),
    CHECK (status IN ('pending', 'accepted'))
)
SQL);
        $this->addSql('CREATE INDEX IDX_FRIENDSHIP_HIGH ON friendships (user_high_id)');
        $this->addSql('CREATE INDEX IDX_FRIENDSHIP_REQUESTER ON friendships (requester_id)');
    }

    public function down(Schema $schema): void { $this->addSql('DROP TABLE friendships'); }
}
