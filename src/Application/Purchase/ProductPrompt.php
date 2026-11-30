<?php

declare(strict_types=1);

namespace App\Application\Purchase;

use App\Domain\Purchase\ProductGroup;

/**
 * How a model names the product behind a receipt position and picks its group, shared by receipt reading and by
 * labelling positions saved earlier, so both agree.
 */
final class ProductPrompt
{
    public static function rules(string $language): string
    {
        $groups = implode("\n", array_map(
            static fn (ProductGroup $group): string => sprintf('  "%s": %s', $group->value, $group->hint()),
            ProductGroup::cases(),
        ));

        return <<<TEXT
            - product: what the item is in one or two words in {$language}, lowercase, singular where natural,
              without brand, size, fat or package: "Молоко Простоквашино 2,5% 930 мл" is "молоко", "Bananas 1 kg" is
              "бананы" in Russian, "Lay's paprika 150 g" is "чипсы". The same goods always get the same product.
              A discount line gets the product of what it discounts, or "скидка" / "discount".
            - group: the kind of goods, one of:
            {$groups}
            TEXT;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function properties(): array
    {
        return [
            'product' => ['type' => 'string'],
            'group'   => [
                'type' => 'string',
                'enum' => array_map(static fn (ProductGroup $group): string => $group->value, ProductGroup::cases()),
            ],
        ];
    }
}
