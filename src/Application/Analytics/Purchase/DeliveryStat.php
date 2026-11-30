<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

final readonly class DeliveryStat
{
    /**
     * @param int $ordersBaseMinor what the receipts with delivery cost in all, delivery included
     */
    public function __construct(
        public int $totalBaseMinor,
        public int $orders,
        public int $ordersBaseMinor,
    ) {
    }

    public function sharePercent(): int
    {
        return $this->ordersBaseMinor > 0 ? (int) round(100 * $this->totalBaseMinor / $this->ordersBaseMinor) : 0;
    }
}
