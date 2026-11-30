<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

final readonly class PurchaseAnalysis
{
    /**
     * @param list<ProductStat> $products   the most often bought first
     * @param list<GroupStat>   $groups     the most spent on first
     * @param list<GroupStat>   $growing    groups bought clearly more than in the period before
     * @param list<PriceStat>   $prices     products bought at least twice, the biggest price change first
     * @param list<StoreStat>   $stores     the most visited first
     * @param bool              $comparable whether the period before had enough receipts to compare with
     * @param int               $unlabelled positions without a product yet
     */
    public function __construct(
        public int $receipts,
        public int $totalBaseMinor,
        public array $products,
        public array $groups,
        public array $growing,
        public array $prices,
        public DeliveryStat $delivery,
        public array $stores,
        public bool $comparable,
        public int $unlabelled,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->receipts === 0;
    }

    public function share(int $amountBaseMinor): int
    {
        return $this->totalBaseMinor > 0 ? (int) round(100 * max(0, $amountBaseMinor) / $this->totalBaseMinor) : 0;
    }
}
