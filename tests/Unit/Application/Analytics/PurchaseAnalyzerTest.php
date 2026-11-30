<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Analytics;

use App\Application\Analytics\Purchase\PurchaseAnalyzer;
use App\Application\Analytics\Purchase\PurchasedItem;
use App\Application\Analytics\Purchase\PurchasedReceipt;
use App\Domain\Purchase\Product;
use App\Domain\Purchase\ProductGroup;
use App\Domain\Purchase\Quantity;
use App\Domain\Purchase\Unit;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class PurchaseAnalyzerTest extends TestCase
{
    public function testProductsAreCountedPerReceiptWithHowOftenAndWeeklySpend(): void
    {
        $analysis = (new PurchaseAnalyzer())->analyze(
            [
                $this->item(1, '2026-11-01', 'Молоко 2,5%', 'молоко', ProductGroup::Dairy, '1', Unit::Piece, 600),
                $this->item(2, '2026-11-05', 'Молоко 3,2%', 'молоко', ProductGroup::Dairy, '2', Unit::Piece, 1300),
                $this->item(3, '2026-11-09', 'Молоко', 'молоко', ProductGroup::Dairy, '1', Unit::Piece, 650),
                $this->item(3, '2026-11-09', 'Хлеб', null, null, '1', Unit::Piece, 450),
                $this->item(3, '2026-11-09', 'Скидка', null, null, '1', Unit::Piece, -100),
            ],
            [],
            [],
            0,
            14,
            2,
        );

        $milk = $analysis->products[0];
        self::assertSame('молоко', $milk->name);
        self::assertSame(3, $milk->purchases);
        self::assertSame(2550, $milk->totalBaseMinor);
        self::assertSame(4, $milk->everyDays);
        self::assertSame(1275, $milk->weeklyBaseMinor);
        self::assertSame('хлеб', $analysis->products[1]->name);
        self::assertNull($analysis->products[1]->everyDays);
        self::assertCount(2, $analysis->products);
        self::assertSame(2, $analysis->unlabelled);
    }

    public function testGroupsGrowingAgainstThePeriodBeforeAreFlagged(): void
    {
        $now = [];

        foreach (['2026-11-02', '2026-11-05', '2026-11-08', '2026-11-09'] as $index => $day) {
            $now[] = $this->item($index + 1, $day, 'Чипсы', 'чипсы', ProductGroup::Sweets, '1', Unit::Piece, 900);
        }

        $now[]    = $this->item(9, '2026-11-09', 'Кефир', 'кефир', ProductGroup::Dairy, '1', Unit::Piece, 700);
        $before   = [$this->item(20, '2026-10-10', 'Чипсы', 'чипсы', ProductGroup::Sweets, '1', Unit::Piece, 900)];
        $analysis = (new PurchaseAnalyzer())->analyze($now, [], $before, 3, 30, 0);

        self::assertSame([], (new PurchaseAnalyzer())->analyze($now, [], $before, 2, 30, 0)->growing);

        self::assertSame(ProductGroup::Sweets, $analysis->groups[0]->group);
        self::assertCount(1, $analysis->growing);
        self::assertSame(4, $analysis->growing[0]->purchases);
        self::assertSame(1, $analysis->growing[0]->previousPurchases);
        self::assertSame(2700, $analysis->growing[0]->growthBaseMinor());
        self::assertTrue($analysis->comparable);
    }

    public function testPricesAreComparedPerKilogramWithTheCheapestShop(): void
    {
        $analysis = (new PurchaseAnalyzer())->analyze(
            [
                $this->item(1, '2026-11-01', 'Сыр', 'сыр', ProductGroup::Dairy, '300', Unit::Gram, 1200, 'SAS'),
                $this->item(2, '2026-11-05', 'Сыр', 'сыр', ProductGroup::Dairy, '0.5', Unit::Kilogram, 2250, 'City'),
                $this->item(3, '2026-11-09', 'Сыр', 'сыр', ProductGroup::Dairy, '0.2', Unit::Kilogram, 1000, 'SAS'),
            ],
            [],
            [],
            0,
            10,
            0,
        );

        $cheese = $analysis->prices[0];
        self::assertSame(Unit::Kilogram, $cheese->unit);
        self::assertSame(4000, $cheese->firstBaseMinor);
        self::assertSame(5000, $cheese->lastBaseMinor);
        self::assertSame(25, $cheese->changePercent());
        self::assertSame(4000, $cheese->cheapestBaseMinor);
        self::assertSame('SAS', $cheese->cheapestStore);
    }

    public function testDeliveryShareAndShops(): void
    {
        $analysis = (new PurchaseAnalyzer())->analyze(
            [],
            [
                new PurchasedReceipt(1, new DateTimeImmutable('2026-11-01'), 'Яндекс Лавка', 5000, 500),
                new PurchasedReceipt(2, new DateTimeImmutable('2026-11-08'), 'яндекс лавка', 4000, 0),
                new PurchasedReceipt(3, new DateTimeImmutable('2026-11-09'), 'SAS', 3000, 0),
            ],
            [],
            0,
            10,
            0,
        );

        self::assertSame(3, $analysis->receipts);
        self::assertSame(12000, $analysis->totalBaseMinor);
        self::assertSame(500, $analysis->delivery->totalBaseMinor);
        self::assertSame(1, $analysis->delivery->orders);
        self::assertSame(10, $analysis->delivery->sharePercent());
        self::assertSame('яндекс лавка', $analysis->stores[0]->name);
        self::assertSame(2, $analysis->stores[0]->receipts);
        self::assertSame(4500, $analysis->stores[0]->averageBaseMinor());
        self::assertSame(7, $analysis->stores[0]->everyDays);
    }

    private function item(
        int $receipt,
        string $day,
        string $name,
        ?string $product,
        ?ProductGroup $group,
        string $quantity,
        Unit $unit,
        int $amount,
        ?string $store = null,
    ): PurchasedItem {
        return new PurchasedItem(
            $receipt,
            new DateTimeImmutable($day),
            $store,
            $name,
            $product === null || $group === null ? null : new Product($product, $group),
            Quantity::of($quantity, $unit),
            $amount,
        );
    }
}
