<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The product and group of receipt positions, budgets per category, and saved AI month reviews.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE receipt_item
                ADD COLUMN product       VARCHAR(64) NULL,
                ADD COLUMN product_group VARCHAR(16) NULL CHECK (product_group IN (
                    'dairy', 'meat', 'fish', 'vegetables', 'fruit', 'bakery', 'grocery', 'sweets', 'drinks',
                    'alcohol', 'ready', 'household', 'care', 'other'
                )),
                ADD CONSTRAINT receipt_item_product CHECK ((product IS NULL) = (product_group IS NULL))
            SQL);
        $this->addSql('CREATE INDEX receipt_item_product_idx ON receipt_item (product)');

        $this->addSql(<<<'SQL'
            CREATE TABLE category_budget (
                category_id  INT         PRIMARY KEY REFERENCES category (id) ON DELETE CASCADE,
                amount_minor BIGINT      NOT NULL CHECK (amount_minor > 0),
                updated_at   TIMESTAMPTZ NOT NULL DEFAULT now()
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE month_review (
                month      CHAR(7)     NOT NULL CHECK (month ~ '^[0-9]{4}-[0-9]{2}$'),
                locale     VARCHAR(5)  NOT NULL CHECK (locale IN ('ru', 'en')),
                provider   VARCHAR(16) NOT NULL,
                review     JSONB       NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                PRIMARY KEY (month, locale)
            )
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE month_review');
        $this->addSql('DROP TABLE category_budget');
        $this->addSql('DROP INDEX receipt_item_product_idx');
        $this->addSql(<<<'SQL'
            ALTER TABLE receipt_item
                DROP CONSTRAINT receipt_item_product,
                DROP COLUMN product_group,
                DROP COLUMN product
            SQL);
    }
}
