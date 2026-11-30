<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Clock\LocalCalendar;
use App\Infrastructure\Persistence\ExpenseRepository;
use App\Infrastructure\Persistence\RecurringExpenseRepository;

/**
 * Finds subscriptions and other payments that repeat every month but are still typed in by hand.
 */
final readonly class RecurringFinder
{
    private const string LOOK_BACK = 'first day of -5 months';

    public function __construct(
        private ExpenseRepository $expenses,
        private RecurringExpenseRepository $recurring,
        private LocalCalendar $calendar,
        private RecurringDetector $detector = new RecurringDetector(),
    ) {
    }

    /**
     * @return list<RecurringCandidate>
     */
    public function find(): array
    {
        $today = $this->calendar->today();

        return $this->detector->detect(
            $this->expenses->oneOffRows($today->modify(self::LOOK_BACK), $today->modify('+1 day')),
            $this->recurring->findActive(),
            $today,
        );
    }
}
