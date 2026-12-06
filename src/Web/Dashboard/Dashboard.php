<?php

declare(strict_types=1);

namespace App\Web\Dashboard;

use App\Application\Analytics\Owner;
use App\Application\Analytics\SpendingAnalysis;
use App\Application\Balance\BalanceReport;
use App\Application\Budget\MonthOutlook;
use App\Application\Expense\ExpenseView;
use App\Application\Participant\Participant;
use App\Application\Reference\Category;
use App\Application\Report\MonthlyReport;
use App\Application\Report\MonthPeriod;
use App\Application\Settlement\SettlementView;

final readonly class Dashboard
{
    /**
     * @param list<ExpenseView>    $expenses newest first
     * @param list<SettlementView> $settlements
     * @param list<Category>       $categories
     * @param list<Participant>    $participants
     * @param list<TrendPoint>     $trend oldest first
     * @param int                  $totalCount expenses in the month before the owner filter
     * @param array<int, int>      $shares     expense id => the filtered participant's share in base minor units,
     *                                         filled only for a participant's whole-spending view
     * @param array<int, int>      $unusual    expense id => the usual amount of its category, for expenses far
     *                                         bigger than that
     */
    public function __construct(
        public MonthPeriod $period,
        public MonthPeriod $current,
        public MonthlyReport $report,
        public BalanceReport $balance,
        public ?DebtLine $debtLine,
        public array $expenses,
        public array $settlements,
        public array $categories,
        public array $participants,
        public array $trend,
        public SpendingAnalysis $owners,
        public ?Owner $filter,
        public int $totalCount,
        public array $shares = [],
        public ?MonthOutlook $outlook = null,
        public array $unusual = [],
    ) {
    }

    public function ownerOf(ExpenseView $expense): Owner
    {
        return $this->owners->ownerFor($expense->payerId, $expense->split);
    }

    /**
     * Expenses with the transfers and debts of the month, newest first. A participant's whole-spending view keeps
     * the ones they took part in; the shared and personal views show expenses only.
     *
     * @return list<TimelineEntry>
     */
    public function timeline(): array
    {
        $settlements = array_filter(
            $this->settlements,
            fn (SettlementView $settlement): bool => $this->filter === null
                || ($this->filter->whole && in_array(
                    $this->filter->participantId,
                    [$settlement->fromId, $settlement->toId],
                    true,
                )),
        );
        $entries = [
            ...array_map(TimelineEntry::ofSettlement(...), array_values($settlements)),
            ...array_map(TimelineEntry::ofExpense(...), $this->expenses),
        ];

        // A stable sort: on the same day transfers go first, then expenses in their own order.
        usort($entries, static fn (TimelineEntry $a, TimelineEntry $b): int => $b->date <=> $a->date);

        return $entries;
    }

    public function categoryShare(int $amountMinor): int
    {
        $max = $this->report->categories[0]->amount->minor ?? 0;

        return $max > 0 ? (int) round(100 * max(0, $amountMinor) / $max) : 0;
    }
}
