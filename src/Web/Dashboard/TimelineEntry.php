<?php

declare(strict_types=1);

namespace App\Web\Dashboard;

use App\Application\Expense\ExpenseView;
use App\Application\Settlement\SettlementView;
use DateTimeImmutable;

/**
 * One row of the month's history: an expense, or a transfer or debt between the participants.
 */
final readonly class TimelineEntry
{
    private function __construct(
        public ?ExpenseView $expense,
        public ?SettlementView $settlement,
        public DateTimeImmutable $date,
    ) {
    }

    public static function ofExpense(ExpenseView $expense): self
    {
        return new self($expense, null, $expense->spentAt);
    }

    public static function ofSettlement(SettlementView $settlement): self
    {
        return new self(null, $settlement, $settlement->settledAt);
    }
}
