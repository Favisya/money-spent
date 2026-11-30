<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Domain\Purchase\Unit;

/**
 * How the price of one product per kilogram, litre or piece moved, and where it was cheapest.
 */
final readonly class PriceStat
{
    public function __construct(
        public string $product,
        public Unit $unit,
        public int $firstBaseMinor,
        public int $lastBaseMinor,
        public int $cheapestBaseMinor,
        public ?string $cheapestStore,
        public int $purchases,
    ) {
    }

    public function changePercent(): int
    {
        return $this->firstBaseMinor > 0
            ? (int) round(100 * ($this->lastBaseMinor - $this->firstBaseMinor) / $this->firstBaseMinor)
            : 0;
    }
}
