<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

final readonly class StoreStat
{
    /**
     * @param int|null $everyDays average days between visits, null after one visit
     */
    public function __construct(
        public string $name,
        public int $receipts,
        public int $totalBaseMinor,
        public ?int $everyDays,
    ) {
    }

    public function averageBaseMinor(): int
    {
        return intdiv($this->totalBaseMinor, max(1, $this->receipts));
    }
}
