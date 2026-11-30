<?php

declare(strict_types=1);

namespace App\Application\Budget;

/**
 * One category's month against its limit, all in base minor units.
 */
final readonly class BudgetStatus
{
    private const int NEAR_PERCENT = 80;

    /**
     * @param int|null $forecastMinor where the current pace leads by the end of the month; null for a past month
     */
    public function __construct(
        public int $categoryId,
        public string $title,
        public int $limitMinor,
        public int $spentMinor,
        public ?int $forecastMinor,
    ) {
    }

    public function percent(): int
    {
        return (int) round(100 * max(0, $this->spentMinor) / $this->limitMinor);
    }

    public function isOver(): bool
    {
        return $this->spentMinor > $this->limitMinor;
    }

    /**
     * Not over yet, but past most of the limit or heading past it at this pace.
     */
    public function isNear(): bool
    {
        return !$this->isOver()
            && ($this->percent() >= self::NEAR_PERCENT || ($this->forecastMinor ?? 0) > $this->limitMinor);
    }

    public function leftMinor(): int
    {
        return $this->limitMinor - $this->spentMinor;
    }
}
