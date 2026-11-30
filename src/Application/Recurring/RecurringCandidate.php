<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Analytics\SpendingRow;

/**
 * Expenses that look like one monthly payment that has no recurring rule yet.
 */
final readonly class RecurringCandidate
{
    /**
     * @param SpendingRow $latest the newest of them, which becomes the recurring expense
     * @param int         $months distinct months it was paid in
     */
    public function __construct(
        public SpendingRow $latest,
        public int $months,
        public int $dayOfMonth,
    ) {
    }
}
