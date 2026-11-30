<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Analytics\SpendingRow;
use App\Application\Expense\ExpenseDraft;
use App\Application\Expense\ExpenseView;
use App\Application\Reference\CurrencyCatalog;
use App\Application\Report\CategoryTotal;
use App\Domain\Balance\LedgerExpense;
use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRate;
use App\Domain\Money\Money;
use App\Domain\Split\SplitType;
use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use UnexpectedValueException;

final readonly class ExpenseRepository
{
    public function __construct(
        private Connection $connection,
        private CurrencyCatalog $currencies,
    ) {
    }

    /**
     * Raw SQL: Query Builder has no ON CONFLICT / RETURNING. A repeated uuid returns the existing id.
     */
    public function insert(ExpenseDraft $draft): int
    {
        $id = $this->connection->fetchOne(
            <<<'SQL'
                INSERT INTO expense (
                    uuid, payer_id, spent_at, amount_minor, currency, rate_to_base,
                    amount_base_minor, category_id, split, note, recurring_id
                )
                VALUES (
                    :uuid, :payer_id, :spent_at, :amount_minor, :currency, :rate_to_base,
                    :amount_base_minor, :category_id, :split, :note, :recurring_id
                )
                ON CONFLICT (uuid) DO NOTHING
                RETURNING id
                SQL,
            [
                'uuid'              => $draft->uuid,
                'payer_id'          => $draft->payerId,
                'spent_at'          => $draft->spentAt->format('Y-m-d'),
                'amount_minor'      => $draft->amount->minor,
                'currency'          => $draft->amount->currency->code,
                'rate_to_base'      => $draft->rate?->rate,
                'amount_base_minor' => $draft->amountBase()?->minor,
                'category_id'       => $draft->categoryId,
                'split'             => $draft->split->value,
                'note'              => $draft->note,
                'recurring_id'      => $draft->recurringId,
            ],
        );

        return $id === false ? $this->idByUuid($draft->uuid) : Row::int(['id' => $id], 'id');
    }

    public function findView(int $id): ?ExpenseView
    {
        $row = $this->viewQuery()
            ->where('e.id = :id')
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeQuery()
            ->fetchAssociative();

        return $row === false ? null : $this->hydrateView($row);
    }

    /**
     * @return list<ExpenseView> active expenses of the period, oldest first
     */
    public function findViews(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $query = $this->viewQuery()->where('e.deleted_at IS NULL');
        $rows  = $this->inPeriod($query, $from, $to)
            ->orderBy('e.spent_at')
            ->addOrderBy('e.id')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->hydrateView(...), $rows);
    }

    /**
     * Active expenses recorded after the moment, oldest first.
     *
     * @return list<ExpenseView>
     */
    public function createdBetween(DateTimeImmutable $after, DateTimeImmutable $until, int $limit): array
    {
        $rows = $this->viewQuery()
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.created_at > :after')
            ->andWhere('e.created_at <= :until')
            ->orderBy('e.created_at')
            ->addOrderBy('e.id')
            ->setMaxResults($limit)
            ->setParameter('after', $after->format('Y-m-d H:i:s.uP'))
            ->setParameter('until', $until->format('Y-m-d H:i:s.uP'))
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map($this->hydrateView(...), $rows);
    }

    /**
     * @param list<int> $ids
     */
    public function linkReceipt(array $ids, int $receiptId): void
    {
        if ($ids === []) {
            return;
        }

        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('receipt_id', ':receipt_id')
            ->where('id IN (:ids)')
            ->setParameter('receipt_id', $receiptId, ParameterType::INTEGER)
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * @return list<int> active expenses recorded from the receipt
     */
    public function idsByReceipt(int $receiptId): array
    {
        $ids = $this->connection->createQueryBuilder()
            ->select('id')
            ->from('expense')
            ->where('receipt_id = :receipt_id')
            ->andWhere('deleted_at IS NULL')
            ->orderBy('id')
            ->setParameter('receipt_id', $receiptId, ParameterType::INTEGER)
            ->executeQuery()
            ->fetchFirstColumn();

        return array_map(static fn (mixed $id): int => Row::int(['id' => $id], 'id'), $ids);
    }

    public function updateNote(int $id, ?string $note): void
    {
        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('note', ':note')
            ->where('id = :id')
            ->andWhere('deleted_at IS NULL')
            ->setParameter('note', $note)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeStatement();
    }

    public function updateCategory(int $id, int $categoryId): void
    {
        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('category_id', ':category_id')
            ->where('id = :id')
            ->andWhere('deleted_at IS NULL')
            ->setParameter('category_id', $categoryId, ParameterType::INTEGER)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * Active expenses with a known rate.
     *
     * @return list<LedgerExpense>
     */
    public function ledger(?DateTimeImmutable $from = null, ?DateTimeImmutable $to = null): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('e.payer_id', 'e.amount_base_minor', 'e.split')
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.amount_base_minor IS NOT NULL')
            ->orderBy('e.id');

        if ($from !== null && $to !== null) {
            $this->inPeriod($query, $from, $to);
        }

        return array_map(
            static fn (array $row): LedgerExpense => new LedgerExpense(
                Row::int($row, 'payer_id'),
                Row::int($row, 'amount_base_minor'),
                SplitType::from(Row::string($row, 'split')),
            ),
            $query->executeQuery()->fetchAllAssociative(),
        );
    }

    /**
     * @return list<CategoryTotal> biggest first, only expenses with a known rate
     */
    public function categoryTotals(DateTimeImmutable $from, DateTimeImmutable $to, Currency $base): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('c.title', 'SUM(e.amount_base_minor) AS total', 'COUNT(e.id) AS cnt')
            ->from('expense', 'e')
            ->innerJoin('e', 'category', 'c', 'c.id = e.category_id')
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.amount_base_minor IS NOT NULL')
            ->groupBy('c.id', 'c.title')
            ->orderBy('total', 'DESC')
            ->addOrderBy('c.title');

        return array_map(
            static fn (array $row): CategoryTotal => new CategoryTotal(
                Row::string($row, 'title'),
                Money::ofMinor(Row::int($row, 'total'), $base),
                Row::int($row, 'cnt'),
            ),
            $this->inPeriod($query, $from, $to)->executeQuery()->fetchAllAssociative(),
        );
    }

    /**
     * @return array<int, int> category id => spent in the base currency, expenses without a rate left out
     */
    public function baseTotalsByCategory(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select('e.category_id', 'SUM(e.amount_base_minor) AS total')
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.amount_base_minor IS NOT NULL')
            ->groupBy('e.category_id');

        $totals = [];

        foreach ($this->inPeriod($query, $from, $to)->executeQuery()->fetchAllAssociative() as $row) {
            $totals[Row::int($row, 'category_id')] = Row::int($row, 'total');
        }

        return $totals;
    }

    /**
     * What the recurring expenses booked in the period cost in the base currency.
     */
    public function recurringBaseTotal(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $query = $this->connection->createQueryBuilder()
            ->select('COALESCE(SUM(e.amount_base_minor), 0)')
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.recurring_id IS NOT NULL');

        return (int) $this->inPeriod($query, $from, $to)->executeQuery()->fetchOne();
    }

    /**
     * Removes a soft-deleted row with this uuid for good, so the same source line can be recorded again.
     */
    public function purgeDeletedByUuid(string $uuid): void
    {
        $this->connection->createQueryBuilder()
            ->delete('expense')
            ->where('uuid = :uuid')
            ->andWhere('deleted_at IS NOT NULL')
            ->setParameter('uuid', $uuid)
            ->executeStatement();
    }

    public function existsByUuid(string $uuid): bool
    {
        return $this->connection->createQueryBuilder()
            ->select('1')
            ->from('expense')
            ->where('uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->executeQuery()
            ->fetchOne() !== false;
    }

    /**
     * @return array<string, int> "Y-m" => total in base minor units, only expenses with a known rate
     */
    public function monthlyTotals(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $query = $this->connection->createQueryBuilder()
            ->select("TO_CHAR(e.spent_at, 'YYYY-MM') AS month", 'SUM(e.amount_base_minor) AS total')
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->andWhere('e.amount_base_minor IS NOT NULL')
            ->groupBy('month')
            ->orderBy('month');

        $totals = [];

        foreach ($this->inPeriod($query, $from, $to)->executeQuery()->fetchAllAssociative() as $row) {
            $totals[Row::string($row, 'month')] = Row::int($row, 'total');
        }

        return $totals;
    }

    /**
     * @return list<SpendingRow>
     */
    public function spendingRows(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->spending($this->inPeriod($this->spendingQuery(), $from, $to));
    }

    /**
     * Expenses not booked by a recurring rule, for spotting what repeats without one.
     *
     * @return list<SpendingRow>
     */
    public function oneOffRows(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        return $this->spending($this->inPeriod($this->spendingQuery(), $from, $to)->andWhere('e.recurring_id IS NULL'));
    }

    private function spendingQuery(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'e.id',
                'e.payer_id',
                'e.spent_at',
                'e.category_id',
                'e.split',
                'e.amount_minor',
                'e.currency',
                'e.amount_base_minor',
                'e.note',
            )
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->orderBy('e.spent_at')
            ->addOrderBy('e.id');
    }

    /**
     * @return list<SpendingRow>
     */
    private function spending(QueryBuilder $query): array
    {
        return array_map(
            fn (array $row): SpendingRow => new SpendingRow(
                Row::int($row, 'id'),
                Row::int($row, 'payer_id'),
                Row::date($row, 'spent_at'),
                Row::int($row, 'category_id'),
                SplitType::from(Row::string($row, 'split')),
                Money::ofMinor(
                    Row::int($row, 'amount_minor'),
                    $this->currencies->get(Row::string($row, 'currency')),
                ),
                Row::nullableInt($row, 'amount_base_minor'),
                Row::nullableString($row, 'note'),
            ),
            $query->executeQuery()->fetchAllAssociative(),
        );
    }

    /**
     * Day, amount and rate change together: the amount in the base currency follows them.
     */
    public function updateMoney(int $id, DateTimeImmutable $spentAt, Money $amount, ?ExchangeRate $rate): void
    {
        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('spent_at', ':spent_at')
            ->set('amount_minor', ':amount_minor')
            ->set('currency', ':currency')
            ->set('rate_to_base', ':rate_to_base')
            ->set('amount_base_minor', ':amount_base_minor')
            ->where('id = :id')
            ->andWhere('deleted_at IS NULL')
            ->setParameter('spent_at', $spentAt->format('Y-m-d'))
            ->setParameter('amount_minor', $amount->minor, ParameterType::INTEGER)
            ->setParameter('currency', $amount->currency->code)
            ->setParameter('rate_to_base', $rate?->rate)
            ->setParameter('amount_base_minor', $rate?->convert($amount)->minor)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeStatement();
    }

    public function updatePayer(int $id, int $payerId, SplitType $split): void
    {
        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('payer_id', ':payer_id')
            ->set('split', ':split')
            ->where('id = :id')
            ->andWhere('deleted_at IS NULL')
            ->setParameter('payer_id', $payerId, ParameterType::INTEGER)
            ->setParameter('split', $split->value)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeStatement();
    }

    public function updateSplit(int $id, SplitType $split): void
    {
        $this->connection->createQueryBuilder()
            ->update('expense')
            ->set('split', ':split')
            ->where('id = :id')
            ->andWhere('deleted_at IS NULL')
            ->setParameter('split', $split->value)
            ->setParameter('id', $id, ParameterType::INTEGER)
            ->executeStatement();
    }

    /**
     * @return string|null "Y-m" of the earliest active expense
     */
    public function firstMonth(): ?string
    {
        $first = $this->connection->createQueryBuilder()
            ->select('MIN(e.spent_at)')
            ->from('expense', 'e')
            ->where('e.deleted_at IS NULL')
            ->executeQuery()
            ->fetchOne();

        return is_string($first) ? substr($first, 0, 7) : null;
    }

    public function findIdByUuid(string $uuid): ?int
    {
        $id = $this->connection->createQueryBuilder()
            ->select('id')
            ->from('expense')
            ->where('uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->executeQuery()
            ->fetchOne();

        return $id === false ? null : Row::int(['id' => $id], 'id');
    }

    private function idByUuid(string $uuid): int
    {
        $id = $this->connection->createQueryBuilder()
            ->select('id')
            ->from('expense')
            ->where('uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->executeQuery()
            ->fetchOne();

        if ($id === false) {
            throw new UnexpectedValueException(sprintf('Expense %s vanished after a conflicting insert.', $uuid));
        }

        return Row::int(['id' => $id], 'id');
    }

    private function inPeriod(QueryBuilder $query, DateTimeImmutable $from, DateTimeImmutable $to): QueryBuilder
    {
        return $query
            ->andWhere('e.spent_at >= :from')
            ->andWhere('e.spent_at < :to')
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'));
    }

    private function viewQuery(): QueryBuilder
    {
        return $this->connection->createQueryBuilder()
            ->select(
                'e.id',
                'e.payer_id',
                'p.name AS payer_name',
                'e.spent_at',
                'e.amount_minor',
                'e.currency',
                'e.rate_to_base',
                'e.amount_base_minor',
                'e.category_id',
                'c.title AS category_title',
                'e.split',
                'e.note',
                'e.deleted_at',
                'e.recurring_id',
                'e.receipt_id',
            )
            ->from('expense', 'e')
            ->innerJoin('e', 'participant', 'p', 'p.id = e.payer_id')
            ->innerJoin('e', 'category', 'c', 'c.id = e.category_id');
    }

    /**
     * @param array<string, mixed> $row
     */
    private function hydrateView(array $row): ExpenseView
    {
        $baseMinor = Row::nullableInt($row, 'amount_base_minor');

        return new ExpenseView(
            Row::int($row, 'id'),
            Row::int($row, 'payer_id'),
            Row::string($row, 'payer_name'),
            Row::date($row, 'spent_at'),
            Money::ofMinor(Row::int($row, 'amount_minor'), $this->currencies->get(Row::string($row, 'currency'))),
            Row::nullableString($row, 'rate_to_base'),
            $baseMinor === null ? null : Money::ofMinor($baseMinor, $this->currencies->base()),
            Row::int($row, 'category_id'),
            Row::string($row, 'category_title'),
            SplitType::from(Row::string($row, 'split')),
            Row::nullableString($row, 'note'),
            Row::nullableString($row, 'deleted_at') !== null,
            Row::nullableInt($row, 'recurring_id'),
            Row::nullableInt($row, 'receipt_id'),
        );
    }
}
