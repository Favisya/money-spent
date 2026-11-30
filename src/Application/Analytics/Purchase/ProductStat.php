<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Domain\Purchase\ProductGroup;

final readonly class ProductStat
{
    /**
     * @param int      $purchases receipts the product was in
     * @param int|null $everyDays average days between purchases, null when bought once
     */
    public function __construct(
        public string $name,
        public ?ProductGroup $group,
        public int $purchases,
        public int $totalBaseMinor,
        public int $weeklyBaseMinor,
        public ?int $everyDays,
    ) {
    }
}
