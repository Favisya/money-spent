<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Analytics;

use App\Application\Analytics\SpendingRow;
use App\Application\Analytics\UnusualDetector;
use App\Application\Report\MonthPeriod;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Domain\Split\SplitType;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class UnusualDetectorTest extends TestCase
{
    public function testAnExpenseThreeTimesTheUsualIsFlaggedWithTheUsualAmount(): void
    {
        $history = [];

        foreach ([10000, 12000, 9000, 11000, 10000] as $index => $amount) {
            $history[] = $this->row($index + 1, '2026-10-0' . ($index + 1), 1, $amount);
        }

        $rows = [
            ...$history,
            $this->row(10, '2026-11-05', 1, 38000),
            $this->row(11, '2026-11-06', 1, 12000),
            $this->row(12, '2026-11-07', 2, 90000),
        ];

        self::assertSame([10 => 10500], (new UnusualDetector())->detect($rows, MonthPeriod::of(2026, 11)));
    }

    private function row(int $id, string $day, int $categoryId, int $amount): SpendingRow
    {
        $amd = new Currency('AMD', 0);

        return new SpendingRow(
            $id,
            1,
            new DateTimeImmutable($day),
            $categoryId,
            SplitType::Equal,
            Money::ofMinor($amount, $amd),
            $amount,
            null,
        );
    }
}
