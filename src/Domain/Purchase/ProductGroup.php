<?php

declare(strict_types=1);

namespace App\Domain\Purchase;

/**
 * What kind of goods a receipt position is, for the purchases analytics.
 */
enum ProductGroup: string
{
    case Dairy      = 'dairy';
    case Meat       = 'meat';
    case Fish       = 'fish';
    case Vegetables = 'vegetables';
    case Fruit      = 'fruit';
    case Bakery     = 'bakery';
    case Grocery    = 'grocery';
    case Sweets     = 'sweets';
    case Drinks     = 'drinks';
    case Alcohol    = 'alcohol';
    case Ready      = 'ready';
    case Household  = 'household';
    case Care       = 'care';
    case Other      = 'other';

    /**
     * The Russian title, which is also its translation key.
     */
    public function title(): string
    {
        return match ($this) {
            self::Dairy      => 'Молочка и яйца',
            self::Meat       => 'Мясо и птица',
            self::Fish       => 'Рыба',
            self::Vegetables => 'Овощи и зелень',
            self::Fruit      => 'Фрукты и ягоды',
            self::Bakery     => 'Хлеб и выпечка',
            self::Grocery    => 'Крупы и бакалея',
            self::Sweets     => 'Сладкое и снеки',
            self::Drinks     => 'Напитки',
            self::Alcohol    => 'Алкоголь',
            self::Ready      => 'Готовая еда',
            self::Household  => 'Для дома',
            self::Care       => 'Гигиена и косметика',
            self::Other      => 'Другое',
        };
    }

    /**
     * How the model is told what belongs here.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Dairy      => 'milk, kefir, yogurt, cheese, butter, sour cream, eggs',
            self::Meat       => 'meat, poultry, sausages, ham, minced meat',
            self::Fish       => 'fish and seafood',
            self::Vegetables => 'vegetables, potatoes, greens, mushrooms',
            self::Fruit      => 'fruit, berries, dried fruit',
            self::Bakery     => 'bread, buns, pastry, lavash',
            self::Grocery    => 'cereals, pasta, flour, sugar, oil, sauces, canned food, spices, tea, coffee',
            self::Sweets     => 'sweets, chocolate, cookies, cakes, ice cream, chips, nuts, snacks',
            self::Drinks     => 'water, juice, soda, energy drinks',
            self::Alcohol    => 'beer, wine, spirits',
            self::Ready      => 'ready meals, salads, sushi, pizza, take-away food',
            self::Household  => 'cleaning, paper towels, bags, dishes, home goods',
            self::Care       => 'hygiene, cosmetics, pharmacy',
            self::Other      => 'anything else, pet food, kids goods',
        };
    }
}
