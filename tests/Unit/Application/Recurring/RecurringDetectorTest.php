<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Recurring;

use App\Application\Analytics\SpendingRow;
use App\Application\Recurring\RecurringDetector;
use App\Application\Recurring\RecurringExpense;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Domain\Split\SplitType;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class RecurringDetectorTest extends TestCase
{
    private const int SUBSCRIPTIONS = 7;
    private const int GROCERIES     = 1;

    private Currency $eur;

    protected function setUp(): void
    {
        $this->eur = new Currency('EUR', 2);
    }

    public function testMonthlyPaymentWithTheSameNoteIsSuggested(): void
    {
        $rows = [
            $this->row(1, '2026-09-10', self::SUBSCRIPTIONS, 1850, 'чатгпт'),
            $this->row(2, '2026-10-11', self::SUBSCRIPTIONS, 1850, 'ЧатГПТ'),
            $this->row(3, '2026-11-09', self::SUBSCRIPTIONS, 1900, 'чатгпт'),
            $this->row(4, '2026-11-02', self::GROCERIES, 12000, 'ашан'),
        ];

        $found = $this->finder()->detect($rows, [], new DateTimeImmutable('2026-11-20'));

        self::assertCount(1, $found);
        self::assertSame(3, $found[0]->latest->id);
        self::assertSame(3, $found[0]->months);
        self::assertSame(10, $found[0]->dayOfMonth);
    }

    public function testGapsDifferentDaysStalePaymentsAndExistingRulesAreSkipped(): void
    {
        $today = new DateTimeImmutable('2026-11-20');
        $gap   = [
            $this->row(1, '2026-08-10', self::SUBSCRIPTIONS, 1850, 'нетфликс'),
            $this->row(2, '2026-10-10', self::SUBSCRIPTIONS, 1850, 'нетфликс'),
        ];
        $days = [
            $this->row(3, '2026-10-02', self::SUBSCRIPTIONS, 1000, 'спортзал'),
            $this->row(4, '2026-11-20', self::SUBSCRIPTIONS, 1000, 'спортзал'),
        ];
        $stale = [
            $this->row(5, '2026-07-05', self::SUBSCRIPTIONS, 500, 'icloud'),
            $this->row(6, '2026-08-05', self::SUBSCRIPTIONS, 500, 'icloud'),
        ];
        $known = [
            $this->row(7, '2026-10-01', self::SUBSCRIPTIONS, 2000, 'интернет'),
            $this->row(8, '2026-11-01', self::SUBSCRIPTIONS, 2000, 'интернет'),
        ];
        $rule = new RecurringExpense(
            1,
            1,
            'Анна',
            Money::ofMinor(2000, $this->eur),
            self::SUBSCRIPTIONS,
            'subscriptions',
            'Подписки',
            SplitType::Equal,
            'Интернет',
            1,
            new DateTimeImmutable('2026-12-01'),
            true,
        );

        self::assertSame([], $this->finder()->detect([...$gap, ...$days, ...$stale, ...$known], [$rule], $today));
    }

    public function testPaymentsWithoutNoteNeedThreeMonths(): void
    {
        $today = new DateTimeImmutable('2026-11-20');
        $two   = [
            $this->row(1, '2026-10-03', self::SUBSCRIPTIONS, 4000, null),
            $this->row(2, '2026-11-03', self::SUBSCRIPTIONS, 4000, null),
        ];

        self::assertSame([], $this->finder()->detect($two, [], $today));

        $three = [$this->row(3, '2026-09-03', self::SUBSCRIPTIONS, 4000, null), ...$two];
        self::assertCount(1, $this->finder()->detect($three, [], $today));
    }

    private function row(int $id, string $day, int $categoryId, int $minor, ?string $note): SpendingRow
    {
        return new SpendingRow(
            $id,
            1,
            new DateTimeImmutable($day),
            $categoryId,
            SplitType::Equal,
            Money::ofMinor($minor, $this->eur),
            $minor * 4,
            $note,
        );
    }

    private function finder(): RecurringDetector
    {
        return new RecurringDetector();
    }
}
