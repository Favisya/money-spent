<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Analytics\Purchase\PurchasedItem;
use App\Application\Analytics\Purchase\PurchasedReceipt;
use App\Application\Purchase\ReceiptStatus;
use App\Domain\Purchase\Product;
use App\Domain\Purchase\Quantity;
use App\Domain\Purchase\Unit;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;

/**
 * Saved receipts for the analytics, in the base currency. A receipt is converted at the rate of its own expense, so
 * a receipt in euro adds up with ones in dram exactly as its expense does; receipts whose expense has no rate yet are
 * left out until it has one.
 */
final readonly class PurchaseStatsRepository
{
    private const string PAID = '(SELECT SUM(e.amount_minor) FROM expense e '
        . 'WHERE e.receipt_id = r.id AND e.deleted_at IS NULL AND e.amount_base_minor IS NOT NULL)';
    private const string BASE = '(SELECT SUM(e.amount_base_minor) FROM expense e '
        . 'WHERE e.receipt_id = r.id AND e.deleted_at IS NULL AND e.amount_base_minor IS NOT NULL)';

    public function __construct(
        private Connection $connection,
    ) {
    }

    /**
     * @return list<PurchasedReceipt>
     */
    public function receipts(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->saved($from, $to)
            ->select(
                'r.id',
                'r.purchased_at',
                'r.store',
                'COALESCE(r.delivery_minor, 0) AS delivery_minor',
                self::PAID . ' AS paid_minor',
                self::BASE . ' AS base_minor',
            )
            ->orderBy('r.purchased_at')
            ->executeQuery()
            ->fetchAllAssociative();

        $receipts = [];

        foreach ($rows as $row) {
            $ratio = self::ratio($row);

            if ($ratio !== null) {
                $receipts[] = new PurchasedReceipt(
                    Row::int($row, 'id'),
                    Row::date($row, 'purchased_at'),
                    Row::nullableString($row, 'store'),
                    Row::int($row, 'base_minor'),
                    (int) round(Row::int($row, 'delivery_minor') * $ratio),
                );
            }
        }

        return $receipts;
    }

    /**
     * @return list<PurchasedItem>
     */
    public function items(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rows = $this->saved($from, $to)
            ->select(
                'r.id',
                'r.purchased_at',
                'r.store',
                'i.name',
                'i.product',
                'i.product_group',
                'i.quantity',
                'i.unit',
                'i.amount_minor',
                self::PAID . ' AS paid_minor',
                self::BASE . ' AS base_minor',
            )
            ->innerJoin('r', 'receipt_item', 'i', 'i.receipt_id = r.id')
            ->orderBy('r.purchased_at')
            ->addOrderBy('i.position')
            ->executeQuery()
            ->fetchAllAssociative();

        $items = [];

        foreach ($rows as $row) {
            $ratio = self::ratio($row);

            if ($ratio !== null) {
                $items[] = new PurchasedItem(
                    Row::int($row, 'id'),
                    Row::date($row, 'purchased_at'),
                    Row::nullableString($row, 'store'),
                    Row::string($row, 'name'),
                    Product::tryOf(
                        (string) Row::nullableString($row, 'product'),
                        (string) Row::nullableString($row, 'product_group'),
                    ),
                    Quantity::of(Row::string($row, 'quantity'), Unit::from(Row::string($row, 'unit'))),
                    (int) round(Row::int($row, 'amount_minor') * $ratio),
                );
            }
        }

        return $items;
    }

    public function receiptCount(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        return (int) $this->saved($from, $to)->select('COUNT(*)')->executeQuery()->fetchOne();
    }

    public function unlabelledCount(): int
    {
        return (int) $this->unlabelled()->select('COUNT(*)')->executeQuery()->fetchOne();
    }

    /**
     * @return list<string> distinct names of saved positions without a product, the most frequent first
     */
    public function unlabelledNames(int $limit): array
    {
        $names = $this->unlabelled()
            ->select('i.name')
            ->groupBy('i.name')
            ->orderBy('COUNT(*)', 'DESC')
            ->addOrderBy('i.name')
            ->setMaxResults($limit)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map('strval', $names);
    }

    /**
     * Labels every unlabelled position with this exact name.
     *
     * @return int positions labelled
     */
    public function label(string $name, Product $product): int
    {
        return (int) $this->connection->createQueryBuilder()
            ->update('receipt_item')
            ->set('product', ':product')
            ->set('product_group', ':group')
            ->where('name = :name')
            ->andWhere('product IS NULL')
            ->setParameter('product', $product->name)
            ->setParameter('group', $product->group->value)
            ->setParameter('name', $name)
            ->executeStatement();
    }

    private function saved(DateTimeImmutable $from, DateTimeImmutable $to): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->from('receipt', 'r')
            ->where('r.deleted_at IS NULL')
            ->andWhere('r.status = :saved')
            ->andWhere('r.purchased_at >= :from')
            ->andWhere('r.purchased_at < :to')
            ->setParameter('saved', ReceiptStatus::Saved->value)
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'));
    }

    private function unlabelled(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->from('receipt_item', 'i')
            ->innerJoin('i', 'receipt', 'r', 'r.id = i.receipt_id')
            ->where('r.deleted_at IS NULL')
            ->andWhere('r.status = :saved')
            ->andWhere('i.product IS NULL')
            ->setParameter('saved', ReceiptStatus::Saved->value, ParameterType::STRING);
    }

    /**
     * The receipt's own rate: its expense in the base currency over its expense as paid.
     *
     * @param array<string, mixed> $row
     */
    private static function ratio(array $row): ?float
    {
        $paid = Row::nullableInt($row, 'paid_minor');
        $base = Row::nullableInt($row, 'base_minor');

        return $paid === null || $base === null || $paid === 0 ? null : $base / $paid;
    }
}
