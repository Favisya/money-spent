<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Monthly spending limits per category, in the base currency.
 */
final readonly class BudgetRepository
{
    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return array<int, int> category id => limit in base minor units
     */
    public function limits(): array
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('category_id', 'amount_minor')
            ->from('category_budget')
            ->executeQuery()
            ->fetchAllAssociative();

        $limits = [];

        foreach ($rows as $row) {
            $limits[Row::int($row, 'category_id')] = Row::int($row, 'amount_minor');
        }

        return $limits;
    }

    /**
     * @param int|null $amountMinor null removes the limit
     */
    public function set(int $categoryId, ?int $amountMinor): void
    {
        if ($amountMinor === null) {
            $this->connection->createQueryBuilder()
                ->delete('category_budget')
                ->where('category_id = :id')
                ->setParameter('id', $categoryId, ParameterType::INTEGER)
                ->executeStatement();

            return;
        }

        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO category_budget (category_id, amount_minor) VALUES (:id, :amount)
                ON CONFLICT (category_id) DO UPDATE SET amount_minor = EXCLUDED.amount_minor, updated_at = now()
                SQL,
            ['id' => $categoryId, 'amount' => $amountMinor],
            ['id' => ParameterType::INTEGER, 'amount' => ParameterType::INTEGER],
        );
    }
}
