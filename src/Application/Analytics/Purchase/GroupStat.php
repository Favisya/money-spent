<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Domain\Purchase\ProductGroup;

/**
 * Spending on one kind of goods, against the same length of time just before.
 */
final readonly class GroupStat
{
    /**
     * @param ProductGroup|null $group null for positions not labelled yet
     */
    public function __construct(
        public ?ProductGroup $group,
        public int $purchases,
        public int $totalBaseMinor,
        public int $previousPurchases,
        public int $previousBaseMinor,
    ) {
    }

    public function growthBaseMinor(): int
    {
        return $this->totalBaseMinor - $this->previousBaseMinor;
    }
}
