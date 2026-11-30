<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use DateTimeImmutable;

/**
 * A saved receipt with what it cost in the base currency, delivery included.
 */
final readonly class PurchasedReceipt
{
    public function __construct(
        public int $id,
        public DateTimeImmutable $purchasedAt,
        public ?string $store,
        public int $totalBaseMinor,
        public int $deliveryBaseMinor,
    ) {
    }
}
