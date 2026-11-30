<?php

declare(strict_types=1);

namespace App\Application\Analytics\Purchase;

use App\Domain\Purchase\Product;
use App\Domain\Purchase\Quantity;
use DateTimeImmutable;

/**
 * One position of a saved receipt with its amount in the base currency.
 */
final readonly class PurchasedItem
{
    public function __construct(
        public int $receiptId,
        public DateTimeImmutable $purchasedAt,
        public ?string $store,
        public string $name,
        public ?Product $product,
        public Quantity $quantity,
        public int $amountBaseMinor,
    ) {
    }

    /**
     * What the analytics group by: the product, or the position name itself until it is labelled.
     */
    public function key(): string
    {
        return $this->product->name ?? mb_strtolower($this->name);
    }
}
