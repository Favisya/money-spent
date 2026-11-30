<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Application\Analytics\AnalysisPeriod;
use App\Application\Clock\LocalCalendar;
use App\Infrastructure\Persistence\PurchaseStatsRepository;

/**
 * What the saved receipts say about a period, compared with the same number of months just before.
 */
final readonly class PurchaseAnalytics
{
    public function __construct(
        private PurchaseStatsRepository $stats,
        private PurchaseAnalyzer $analyzer,
        private LocalCalendar $calendar,
    ) {
    }

    public function analyze(AnalysisPeriod $period): PurchaseAnalysis
    {
        $previous = AnalysisPeriod::lastMonths($period->from->previous(), $period->monthCount());

        return $this->analyzer->analyze(
            $this->stats->items($period->start(), $period->endExclusive()),
            $this->stats->receipts($period->start(), $period->endExclusive()),
            $this->stats->items($previous->start(), $previous->endExclusive()),
            $this->stats->receiptCount($previous->start(), $previous->endExclusive()),
            $period->elapsedDays($this->calendar->today()),
            $this->stats->unlabelledCount(),
        );
    }
}
