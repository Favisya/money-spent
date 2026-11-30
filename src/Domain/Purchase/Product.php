<?php

declare(strict_types=1);

namespace App\Domain\Purchase;

use InvalidArgumentException;

/**
 * What a receipt position is regardless of brand and package, so the same goods from different receipts add up:
 * "Молоко Простоквашино 2,5% 930 мл" is "молоко" in the dairy group.
 */
final readonly class Product
{
    public const int NAME_LENGTH = 64;

    public string $name;

    public function __construct(
        string $name,
        public ProductGroup $group,
    ) {
        $name = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));

        if ($name === '') {
            throw new InvalidArgumentException('A product needs a name.');
        }

        $this->name = mb_substr($name, 0, self::NAME_LENGTH);
    }

    /**
     * A product from loosely filled values, or null when there is no name to group by.
     */
    public static function tryOf(string $name, string $group): ?self
    {
        if (trim($name) === '') {
            return null;
        }

        return new self($name, ProductGroup::tryFrom(trim($group)) ?? ProductGroup::Other);
    }
}
