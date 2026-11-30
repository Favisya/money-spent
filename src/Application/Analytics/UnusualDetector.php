<?php

declare(strict_types=1);

namespace App\Application\Analytics;

use App\Application\Report\MonthPeriod;

/**
 * Pure detection: an expense is unusual at three times the median of its category, once the category has enough
 * history to tell.
 */
final readonly class UnusualDetector
{
    private const int MIN_HISTORY = 5;
    private const int FACTOR      = 3;

    /**
     * @param list<SpendingRow> $rows the month and the history before it
     *
     * @return array<int, int>
     */
    public function detect(array $rows, MonthPeriod $period): array
    {
        $byCategory = [];

        foreach ($rows as $row) {
            if (($row->amountBaseMinor ?? 0) > 0) {
                $byCategory[$row->categoryId][$row->id] = (int) $row->amountBaseMinor;
            }
        }

        $unusual = [];

        foreach ($rows as $row) {
            $amount = $row->amountBaseMinor ?? 0;

            if ($amount <= 0 || $row->spentAt < $period->start()) {
                continue;
            }

            $others = $byCategory[$row->categoryId];
            unset($others[$row->id]);

            if (count($others) < self::MIN_HISTORY) {
                continue;
            }

            $usual = self::median(array_values($others));

            if ($usual > 0 && $amount >= self::FACTOR * $usual) {
                $unusual[$row->id] = $usual;
            }
        }

        return $unusual;
    }

    /**
     * @param non-empty-list<int> $amounts
     */
    private static function median(array $amounts): int
    {
        sort($amounts);
        $middle = intdiv(count($amounts), 2);

        return count($amounts) % 2 === 1
            ? $amounts[$middle]
            : intdiv($amounts[$middle - 1] + $amounts[$middle], 2);
    }
}
