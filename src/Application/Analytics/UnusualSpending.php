<?php

declare(strict_types=1);

namespace App\Application\Analytics;

use App\Application\Report\MonthPeriod;
use App\Infrastructure\Persistence\ExpenseRepository;

/**
 * Expenses of a month far bigger than what their category usually costs.
 */
final readonly class UnusualSpending
{
    private const string HISTORY = '-180 days';

    public function __construct(
        private ExpenseRepository $expenses,
        private UnusualDetector $detector = new UnusualDetector(),
    ) {
    }

    /**
     * @return array<int, int> expense id => the usual amount of its category, in base minor units
     */
    public function find(MonthPeriod $period): array
    {
        return $this->detector->detect(
            $this->expenses->spendingRows($period->start()->modify(self::HISTORY), $period->endExclusive()),
            $period,
        );
    }
}
