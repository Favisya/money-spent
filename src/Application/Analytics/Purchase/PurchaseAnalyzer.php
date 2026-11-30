<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Domain\Purchase\ProductGroup;
use DateTimeImmutable;

/**
 * Pure aggregation of saved receipts for the analytics page; no I/O.
 */
final readonly class PurchaseAnalyzer
{
    private const int TOP_PRODUCTS    = 12;
    private const int TOP_PRICES      = 10;
    private const int TOP_STORES      = 8;
    private const int MIN_GROWING     = 3;
    private const int MIN_NEW_GROUP   = 6;
    private const int MIN_PREVIOUS    = 3;
    private const float GROWTH_FACTOR = 1.5;
    private const int DAYS_IN_WEEK    = 7;
    private const string UNLABELLED   = '';

    /**
     * @param list<PurchasedItem>    $items
     * @param list<PurchasedReceipt> $receipts
     * @param list<PurchasedItem>    $previousItems    the same length of time just before, for the comparison
     * @param int                    $previousReceipts receipts in that time; too few make the comparison meaningless
     * @param int                    $days          days of the period that already started
     */
    public function analyze(
        array $items,
        array $receipts,
        array $previousItems,
        int $previousReceipts,
        int $days,
        int $unlabelled,
    ): PurchaseAnalysis {
        $groups     = $this->groups($items, $previousItems);
        $comparable = $previousReceipts >= self::MIN_PREVIOUS;

        return new PurchaseAnalysis(
            count($receipts),
            array_sum(array_map(static fn (PurchasedReceipt $receipt): int => $receipt->totalBaseMinor, $receipts)),
            $this->products($items, $days),
            $groups,
            $comparable ? $this->growing($groups) : [],
            $this->prices($items),
            $this->delivery($receipts),
            $this->stores($receipts),
            $comparable,
            $unlabelled,
        );
    }

    /**
     * @param list<PurchasedItem> $items
     *
     * @return list<ProductStat>
     */
    private function products(array $items, int $days): array
    {
        $byProduct = [];

        foreach ($items as $item) {
            if ($item->amountBaseMinor <= 0) {
                continue;
            }

            $byProduct[$item->key()][] = $item;
        }

        $stats = [];

        foreach ($byProduct as $name => $bought) {
            $total   = array_sum(array_map(static fn (PurchasedItem $item): int => $item->amountBaseMinor, $bought));
            $stats[] = new ProductStat(
                (string) $name,
                $bought[0]->product?->group,
                count(array_unique(array_map(static fn (PurchasedItem $item): int => $item->receiptId, $bought))),
                $total,
                (int) round($total * self::DAYS_IN_WEEK / max(1, $days)),
                $this->everyDays(array_map(static fn (PurchasedItem $item) => $item->purchasedAt, $bought)),
            );
        }

        usort(
            $stats,
            static fn (ProductStat $a, ProductStat $b): int => [$b->purchases, $b->totalBaseMinor]
                <=> [$a->purchases, $a->totalBaseMinor],
        );

        return array_slice($stats, 0, self::TOP_PRODUCTS);
    }

    /**
     * @param list<PurchasedItem> $items
     * @param list<PurchasedItem> $previousItems
     *
     * @return list<GroupStat>
     */
    private function groups(array $items, array $previousItems): array
    {
        $now    = $this->byGroup($items);
        $before = $this->byGroup($previousItems);
        $stats  = [];

        foreach ($now as $key => [$purchases, $total]) {
            $stats[] = new GroupStat(
                ProductGroup::tryFrom((string) $key),
                $purchases,
                $total,
                $before[$key][0] ?? 0,
                $before[$key][1] ?? 0,
            );
        }

        usort($stats, static fn (GroupStat $a, GroupStat $b): int => $b->totalBaseMinor <=> $a->totalBaseMinor);

        return $stats;
    }

    /**
     * @param list<PurchasedItem> $items
     *
     * @return array<string, array{int, int}> group => [positions bought, amount]
     */
    private function byGroup(array $items): array
    {
        $groups = [];

        foreach ($items as $item) {
            $key = $item->product->group->value ?? self::UNLABELLED;
            $groups[$key] ??= [0, 0];
            $groups[$key][0] += $item->amountBaseMinor > 0 ? 1 : 0;
            $groups[$key][1] += $item->amountBaseMinor;
        }

        return $groups;
    }

    /**
     * Labelled groups bought at least a few times and clearly more often or for clearly more than before.
     *
     * @param list<GroupStat> $groups
     *
     * @return list<GroupStat>
     */
    private function growing(array $groups): array
    {
        $growing = array_values(array_filter(
            $groups,
            static fn (GroupStat $group): bool => $group->group !== null
                && $group->purchases >= ($group->previousPurchases === 0 ? self::MIN_NEW_GROUP : self::MIN_GROWING)
                && $group->growthBaseMinor() > 0
                && (
                    $group->purchases >= self::GROWTH_FACTOR * $group->previousPurchases
                    || $group->totalBaseMinor >= self::GROWTH_FACTOR * $group->previousBaseMinor
                ),
        ));

        usort($growing, static fn (GroupStat $a, GroupStat $b): int => $b->growthBaseMinor() <=> $a->growthBaseMinor());

        return $growing;
    }

    /**
     * @param list<PurchasedItem> $items
     *
     * @return list<PriceStat>
     */
    private function prices(array $items): array
    {
        $byProduct = [];

        foreach ($items as $item) {
            $quantity = (float) $item->quantity->value / $item->quantity->unit->perBase();

            if ($item->product === null || $item->amountBaseMinor <= 0 || $quantity <= 0) {
                continue;
            }

            $unit                                                   = $item->quantity->unit->base();
            $byProduct[$item->product->name . '|' . $unit->value][] = [
                $item,
                (int) round($item->amountBaseMinor / $quantity),
            ];
        }

        $stats = [];

        foreach ($byProduct as $bought) {
            if (count($bought) < 2) {
                continue;
            }

            usort($bought, static fn (array $a, array $b): int => $a[0]->purchasedAt <=> $b[0]->purchasedAt);
            $cheapest = $bought[0];

            foreach ($bought as $entry) {
                $cheapest = $entry[1] < $cheapest[1] ? $entry : $cheapest;
            }

            [$first] = $bought;
            $last    = $bought[array_key_last($bought)];
            $stats[] = new PriceStat(
                (string) $first[0]->product?->name,
                $first[0]->quantity->unit->base(),
                $first[1],
                $last[1],
                $cheapest[1],
                $cheapest[0]->store,
                count($bought),
            );
        }

        usort(
            $stats,
            static fn (PriceStat $a, PriceStat $b): int => abs($b->changePercent()) <=> abs($a->changePercent()),
        );

        return array_slice($stats, 0, self::TOP_PRICES);
    }

    /**
     * @param list<PurchasedReceipt> $receipts
     */
    private function delivery(array $receipts): DeliveryStat
    {
        $delivered = array_filter(
            $receipts,
            static fn (PurchasedReceipt $receipt): bool => $receipt->deliveryBaseMinor > 0,
        );

        return new DeliveryStat(
            array_sum(array_map(static fn (PurchasedReceipt $receipt): int => $receipt->deliveryBaseMinor, $delivered)),
            count($delivered),
            array_sum(array_map(static fn (PurchasedReceipt $receipt): int => $receipt->totalBaseMinor, $delivered)),
        );
    }

    /**
     * @param list<PurchasedReceipt> $receipts
     *
     * @return list<StoreStat>
     */
    private function stores(array $receipts): array
    {
        $byStore = [];

        foreach ($receipts as $receipt) {
            $name = trim((string) $receipt->store);

            if ($name !== '') {
                $byStore[mb_strtolower($name)][] = $receipt;
            }
        }

        $stats = [];

        foreach ($byStore as $visits) {
            usort(
                $visits,
                static fn (PurchasedReceipt $a, PurchasedReceipt $b): int => $a->purchasedAt <=> $b->purchasedAt,
            );
            $stats[] = new StoreStat(
                trim((string) $visits[array_key_last($visits)]->store),
                count($visits),
                array_sum(array_map(static fn (PurchasedReceipt $receipt): int => $receipt->totalBaseMinor, $visits)),
                $this->everyDays(array_map(static fn (PurchasedReceipt $receipt) => $receipt->purchasedAt, $visits)),
            );
        }

        usort(
            $stats,
            static fn (StoreStat $a, StoreStat $b): int => [$b->receipts, $b->totalBaseMinor]
                <=> [$a->receipts, $a->totalBaseMinor],
        );

        return array_slice($stats, 0, self::TOP_STORES);
    }

    /**
     * Average days between distinct purchase days; null when everything was bought on one day.
     *
     * @param list<DateTimeImmutable> $dates
     */
    private function everyDays(array $dates): ?int
    {
        $days = array_values(array_unique(array_map(
            static fn (DateTimeImmutable $date): string => $date->format('Y-m-d'),
            $dates,
        )));

        if (count($days) < 2) {
            return null;
        }

        sort($days);
        $first = new DateTimeImmutable($days[0]);
        $span  = (int) $first->diff(new DateTimeImmutable($days[array_key_last($days)]))->days;

        return max(1, (int) round($span / (count($days) - 1)));
    }
}
