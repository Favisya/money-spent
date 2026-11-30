<?php

declare(strict_types=1);

namespace App\Application\Analytics\Review;

use App\Application\Ai\AiLanguage;
use App\Application\Ai\AiRequest;
use App\Application\Ai\Assistant;
use App\Application\Analytics\AnalysisPeriod;
use App\Application\Analytics\Purchase\GroupStat;
use App\Application\Analytics\Purchase\PurchaseAnalytics;
use App\Application\Analytics\SpendingRow;
use App\Application\Budget\MonthOutlookService;
use App\Application\Clock\LocalCalendar;
use App\Application\Reference\CurrencyCatalog;
use App\Application\Report\MonthPeriod;
use App\Application\UserError;
use App\Domain\Money\Money;
use App\Infrastructure\Persistence\CategoryRepository;
use App\Infrastructure\Persistence\ExpenseRepository;
use App\Infrastructure\Persistence\MonthReviewRepository;

/**
 * Writes a short review of a month with the chosen model: the facts are computed here, the model only reads them
 * and says what grew and what could be cut.
 */
final readonly class MonthReviewer
{
    public const string NAME   = 'month_review';
    private const int TOP_ROWS = 6;

    public function __construct(
        private Assistant $assistant,
        private MonthReviewRepository $reviews,
        private ExpenseRepository $expenses,
        private CategoryRepository $categories,
        private PurchaseAnalytics $purchases,
        private MonthOutlookService $outlook,
        private CurrencyCatalog $currencies,
        private LocalCalendar $calendar,
    ) {
    }

    public function latest(MonthPeriod $month, string $locale): ?MonthReview
    {
        return $this->reviews->find($month, $locale);
    }

    public function review(MonthPeriod $month, string $locale): MonthReview
    {
        $facts = $this->facts($month);

        if ($facts === null) {
            throw new UserError('За этот месяц трат нет — разбирать нечего.');
        }

        $answer = $this->assistant->ask(new AiRequest(
            self::NAME,
            $this->instructions(AiLanguage::name($locale)),
            "Facts about {$month->key()}:\n<facts>\n{$facts}\n</facts>",
            [
                'type'                 => 'object',
                'additionalProperties' => false,
                'required'             => ['summary', 'points'],
                'properties'           => [
                    'summary' => ['type' => 'string'],
                    'points'  => ['type' => 'array', 'items' => ['type' => 'string']],
                ],
            ],
        ));
        $review = MonthReview::fromArray($answer->data, $answer->provider, $this->calendar->today());

        if ($review->isEmpty()) {
            throw new UserError('ИИ ответил не по формату — попробуй ещё раз.');
        }

        $this->reviews->save($month, $locale, $review);

        return $review;
    }

    private function instructions(string $language): string
    {
        return <<<TEXT
            You review one month of a couple's spending for them, in {$language}, like a sensible friend who is good
            with money. Use only the facts given: name categories, goods and amounts from them, never invent numbers.
            - summary: two or three sentences about the month: the total, how it compares with the month before,
              and the one thing that stands out most.
            - points: three to six short points. First what grew or went over a budget and by how much, then two or
              three concrete, realistic things to cut or watch next month, each tied to a fact. No generic advice,
              no moralizing, no lists of everything.
            Amounts are in {$this->currencies->base()->code} unless another currency is written next to them.
            An expense both people paid half each is stored as two equal expenses with the same day, category and
            note: that is one shared payment, never a duplicate.
            TEXT;
    }

    private function facts(MonthPeriod $month): ?string
    {
        $now    = $this->expenses->baseTotalsByCategory($month->start(), $month->endExclusive());
        $prior  = $month->previous();
        $before = $this->expenses->baseTotalsByCategory($prior->start(), $prior->endExclusive());

        if ($now === []) {
            return null;
        }

        $titles = [];

        foreach ($this->categories->findAll() as $category) {
            $titles[$category->id] = $category->title;
        }

        arsort($now);
        $lines = [
            sprintf(
                'Total: %s (month before: %s)',
                $this->amount(array_sum($now)),
                $this->amount(array_sum($before)),
            ),
        ];
        $lines[] = 'By category, this month (month before):';

        foreach ($now as $categoryId => $total) {
            $lines[] = sprintf(
                '- %s: %s (%s)',
                $titles[$categoryId] ?? '?',
                $this->amount($total),
                $this->amount($before[$categoryId] ?? 0),
            );
        }

        foreach ($this->biggest($month) as $row) {
            $lines[] = sprintf(
                'Big expense: %s %s, %s%s',
                $row->spentAt->format('d.m'),
                $titles[$row->categoryId] ?? '?',
                $this->amount((int) $row->amountBaseMinor),
                $row->note === null ? '' : ', note "' . $row->note . '"',
            );
        }

        $outlook = $this->outlook->build($month);

        foreach ($outlook->budgets as $budget) {
            $lines[] = sprintf(
                'Budget %s: limit %s, spent %s%s',
                $budget->title,
                $this->amount($budget->limitMinor),
                $this->amount($budget->spentMinor),
                $budget->forecastMinor === null
                    ? ''
                    : ', at this pace by month end ' . $this->amount($budget->forecastMinor),
            );
        }

        if ($outlook->forecastMinor !== null) {
            $lines[] = 'The month is not over; at this pace it ends near ' . $this->amount($outlook->forecastMinor);
        }

        return implode("\n", [...$lines, ...$this->purchaseFacts($month)]);
    }

    /**
     * @return list<SpendingRow>
     */
    private function biggest(MonthPeriod $month): array
    {
        $rows = array_values(array_filter(
            $this->expenses->spendingRows($month->start(), $month->endExclusive()),
            static fn (SpendingRow $row): bool => ($row->amountBaseMinor ?? 0) > 0,
        ));
        usort($rows, static fn (SpendingRow $a, SpendingRow $b): int => $b->amountBaseMinor <=> $a->amountBaseMinor);

        return array_slice($rows, 0, self::TOP_ROWS);
    }

    /**
     * @return list<string>
     */
    private function purchaseFacts(MonthPeriod $month): array
    {
        $purchases = $this->purchases->analyze(new AnalysisPeriod($month, $month));

        if ($purchases->isEmpty()) {
            return [];
        }

        $lines = [
            sprintf(
                'Groceries from %d receipts: %s',
                $purchases->receipts,
                $this->amount($purchases->totalBaseMinor),
            ),
        ];

        foreach (array_slice($purchases->groups, 0, self::TOP_ROWS) as $group) {
            $lines[] = sprintf(
                '- %s: %s, %d positions (month before: %s, %d)',
                $group->group?->title() ?? 'unlabelled',
                $this->amount($group->totalBaseMinor),
                $group->purchases,
                $this->amount($group->previousBaseMinor),
                $group->previousPurchases,
            );
        }

        foreach (array_slice($purchases->products, 0, self::TOP_ROWS) as $product) {
            $lines[] = sprintf(
                'Often bought: %s, %d times, %s',
                $product->name,
                $product->purchases,
                $this->amount($product->totalBaseMinor),
            );
        }

        if ($purchases->delivery->orders > 0) {
            $lines[] = sprintf(
                'Delivery and service fees: %s over %d orders',
                $this->amount($purchases->delivery->totalBaseMinor),
                $purchases->delivery->orders,
            );
        }

        $growing = array_map(
            static fn (GroupStat $group): string => (string) $group->group?->title(),
            $purchases->growing,
        );

        if ($growing !== []) {
            $lines[] = 'Groups bought clearly more than the month before: ' . implode(', ', $growing);
        }

        return $lines;
    }

    private function amount(int $minor): string
    {
        return Money::ofMinor($minor, $this->currencies->base())->toDecimal();
    }
}
