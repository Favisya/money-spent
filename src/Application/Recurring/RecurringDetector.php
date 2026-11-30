<?php

declare(strict_types=1);

namespace App\Application\Recurring;

use App\Application\Analytics\SpendingRow;
use DateTimeImmutable;

/**
 * Pure detection of a monthly payment without a rule: the same category and note, about the same amount, on about
 * the same day, in consecutive months up to now.
 */
final readonly class RecurringDetector
{
    private const int MIN_MONTHS_WITH_NOTE = 2;
    private const int MIN_MONTHS_NO_NOTE   = 3;
    private const float AMOUNT_TOLERANCE   = 0.1;
    private const int DAY_TOLERANCE        = 4;
    private const int RECENT_MONTHS        = 1;

    /**
     * @param list<SpendingRow>      $rows   expenses without a recurring rule, oldest first
     * @param list<RecurringExpense> $active recurring rules already set up
     *
     * @return list<RecurringCandidate>
     */
    public function detect(array $rows, array $active, DateTimeImmutable $today): array
    {
        $groups = [];

        foreach ($rows as $row) {
            if ($row->amount->isPositive()) {
                $groups[$row->categoryId . '|' . $row->amount->currency->code . '|' . self::note($row->note)][] = $row;
            }
        }

        $candidates = [];

        foreach ($groups as $group) {
            $candidate = $this->candidate($group, $today);

            if ($candidate !== null && !self::isCovered($candidate->latest, $active)) {
                $candidates[] = $candidate;
            }
        }

        usort(
            $candidates,
            static fn (RecurringCandidate $a, RecurringCandidate $b): int => $b->months <=> $a->months
                ?: $b->latest->amount->minor <=> $a->latest->amount->minor,
        );

        return $candidates;
    }

    /**
     * @param non-empty-list<SpendingRow> $rows one category, currency and note
     */
    private function candidate(array $rows, DateTimeImmutable $today): ?RecurringCandidate
    {
        $latest  = $rows[array_key_last($rows)];
        $similar = array_values(array_filter(
            $rows,
            static fn (SpendingRow $row): bool => abs($row->amount->minor - $latest->amount->minor)
                <= self::AMOUNT_TOLERANCE * $latest->amount->minor,
        ));

        $byMonth = [];

        foreach ($similar as $row) {
            $byMonth[$row->spentAt->format('Y-m')] = $row;
        }

        ksort($byMonth);
        $months = self::consecutiveUpToLatest(array_keys($byMonth));
        $needed = self::note($latest->note) === '' ? self::MIN_MONTHS_NO_NOTE : self::MIN_MONTHS_WITH_NOTE;
        $recent = $today->modify(sprintf('first day of -%d months', self::RECENT_MONTHS))->format('Y-m');

        if (count($months) < $needed || end($months) < $recent) {
            return null;
        }

        $days = array_map(static fn (string $month): int => (int) $byMonth[$month]->spentAt->format('j'), $months);
        sort($days);
        $median = $days[intdiv(count($days), 2)];

        foreach ($days as $day) {
            if (abs($day - $median) > self::DAY_TOLERANCE) {
                return null;
            }
        }

        return new RecurringCandidate($byMonth[end($months)], count($months), $median);
    }

    /**
     * The run of months right before and including the latest one, without a gap.
     *
     * @param list<string> $months "Y-m", sorted
     *
     * @return list<string>
     */
    private static function consecutiveUpToLatest(array $months): array
    {
        $run = [];

        foreach (array_reverse($months) as $month) {
            $expected = $run === []
                ? $month
                : (new DateTimeImmutable($run[0] . '-01'))->modify('-1 month')->format('Y-m');

            if ($month !== $expected) {
                break;
            }

            array_unshift($run, $month);
        }

        return $run;
    }

    /**
     * @param list<RecurringExpense> $active
     */
    private static function isCovered(SpendingRow $row, array $active): bool
    {
        foreach ($active as $recurring) {
            $sameAmount = $recurring->amount->currency->equals($row->amount->currency)
                && abs($recurring->amount->minor - $row->amount->minor)
                    <= self::AMOUNT_TOLERANCE * $row->amount->minor;
            $sameNote = self::note($recurring->note) === self::note($row->note);

            if ($recurring->categoryId === $row->categoryId && ($sameNote || $sameAmount)) {
                return true;
            }
        }

        return false;
    }

    private static function note(?string $note): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $note)));
    }
}
