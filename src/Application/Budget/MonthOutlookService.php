<?php

declare(strict_types=1);

namespace App\Application\Budget;

use App\Application\Clock\LocalCalendar;
use App\Application\Recurring\RecurringExpense;
use App\Application\Reference\Category;
use App\Application\Reference\CurrencyCatalog;
use App\Application\Report\MonthPeriod;
use App\Domain\Money\Currency;
use App\Domain\Money\ExchangeRate;
use App\Infrastructure\Persistence\BudgetRepository;
use App\Infrastructure\Persistence\CategoryRepository;
use App\Infrastructure\Persistence\ExchangeRateRepository;
use App\Infrastructure\Persistence\ExpenseRepository;
use App\Infrastructure\Persistence\RecurringExpenseRepository;
use DateTimeImmutable;

/**
 * Where the month is heading: the total at the current pace plus the recurring expenses still to come, and every
 * category with a limit against it.
 */
final readonly class MonthOutlookService
{
    private const int MIN_DAYS = 3;

    public function __construct(
        private ExpenseRepository $expenses,
        private BudgetRepository $budgets,
        private CategoryRepository $categories,
        private RecurringExpenseRepository $recurring,
        private ExchangeRateRepository $rates,
        private CurrencyCatalog $currencies,
        private LocalCalendar $calendar,
    ) {
    }

    public function build(MonthPeriod $period): MonthOutlook
    {
        $today   = $this->calendar->today();
        $totals  = $this->expenses->baseTotalsByCategory($period->start(), $period->endExclusive());
        $current = MonthPeriod::containing($today)->key() === $period->key();
        $elapsed = (int) $today->format('j');
        $pace    = $current && $elapsed >= self::MIN_DAYS;
        $left    = (int) $period->start()->format('t') - $elapsed;

        $upcoming = $current ? $this->upcomingRecurring($period) : 0;
        $total    = array_sum($totals);
        $variable = $total - $this->expenses->recurringBaseTotal($period->start(), $period->endExclusive());
        $forecast = $pace ? $total + $upcoming + (int) round($variable / $elapsed * $left) : null;

        $atPace = $pace ? static fn (int $spent): int => $spent + (int) round($spent / $elapsed * $left) : null;

        return new MonthOutlook($forecast, $upcoming, $this->budgets($totals, $atPace));
    }

    /**
     * @param array<int, int>           $totals category id => spent
     * @param (callable(int): int)|null $atPace the end-of-month amount at the current pace
     *
     * @return list<BudgetStatus>
     */
    private function budgets(array $totals, ?callable $atPace): array
    {
        $titles = [];

        foreach ($this->categories->findAll() as $category) {
            $titles[$category->id] = $category;
        }

        $statuses = [];

        foreach ($this->budgets->limits() as $categoryId => $limit) {
            $category = $titles[$categoryId] ?? null;

            if (!$category instanceof Category) {
                continue;
            }

            $spent      = $totals[$categoryId] ?? 0;
            $statuses[] = new BudgetStatus(
                $categoryId,
                $category->title,
                $limit,
                $spent,
                $atPace === null ? null : $atPace($spent),
            );
        }

        usort($statuses, static fn (BudgetStatus $a, BudgetStatus $b): int => $b->percent() <=> $a->percent());

        return $statuses;
    }

    /**
     * Active recurring expenses whose day in this month has not come yet, at the latest known rate.
     */
    private function upcomingRecurring(MonthPeriod $period): int
    {
        $base  = $this->currencies->base();
        $today = $this->calendar->today();
        $sum   = 0;

        foreach ($this->recurring->findActive() as $recurring) {
            if ($recurring->nextMonth->format('Y-m') !== $period->key() || $recurring->nextDate() <= $today) {
                continue;
            }

            $sum += $this->inBase($recurring, $base, $today);
        }

        return $sum;
    }

    private function inBase(RecurringExpense $recurring, Currency $base, DateTimeImmutable $today): int
    {
        if ($recurring->amount->currency->equals($base)) {
            return $recurring->amount->minor;
        }

        $latest = $this->rates->latestOnOrBefore($recurring->amount->currency->code, $today);

        return $latest === null
            ? 0
            : (new ExchangeRate($recurring->amount->currency, $base, $latest['rate'], $latest['date']))
                ->convert($recurring->amount)
                ->minor;
    }
}
