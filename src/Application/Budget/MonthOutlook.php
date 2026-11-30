<?php

declare(strict_types=1);

namespace App\Application\Budget;

final readonly class MonthOutlook
{
    /**
     * @param int|null           $forecastMinor the month total expected at the current pace, base minor units;
     *                                          null for a past month or too early in the month to tell
     * @param list<BudgetStatus> $budgets       categories with a limit, the most used limit first
     */
    public function __construct(
        public ?int $forecastMinor,
        public int $upcomingRecurringMinor,
        public array $budgets,
    ) {
    }
}
