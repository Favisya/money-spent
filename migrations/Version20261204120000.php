<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Debts between participants: stored with settlements as money the creditor handed to the debtor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE settlement
                ADD COLUMN kind VARCHAR(16) NOT NULL DEFAULT 'transfer' CHECK (kind IN ('transfer', 'debt'))
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settlement DROP COLUMN kind');
    }
}
