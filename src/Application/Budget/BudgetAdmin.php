<?php

declare(strict_types=1);

namespace App\Application\Budget;

use App\Application\Purchase\MoneyText;
use App\Application\Reference\CurrencyCatalog;
use App\Application\UserError;
use App\Infrastructure\Persistence\BudgetRepository;

/**
 * Sets a category's monthly limit from what the person typed, in the base currency.
 */
final readonly class BudgetAdmin
{
    private const int MAX_MINOR = 1_000_000_000_000;

    public function __construct(
        private BudgetRepository $budgets,
        private CurrencyCatalog $currencies,
    ) {
    }

    /**
     * @return array<int, int> category id => limit in base minor units
     */
    public function limits(): array
    {
        return $this->budgets->limits();
    }

    /**
     * An empty text or zero removes the limit.
     */
    public function set(int $categoryId, string $text): void
    {
        $text = trim($text);

        if ($text === '') {
            $this->budgets->set($categoryId, null);

            return;
        }

        $base  = $this->currencies->base();
        $limit = MoneyText::parse($text, $base);

        if ($limit === null || $limit->isNegative() || $limit->minor > self::MAX_MINOR) {
            throw new UserError('Лимит — число в %currency%, например 150000, или пусто, чтобы убрать.', [
                '%currency%' => $base->code,
            ]);
        }

        $this->budgets->set($categoryId, $limit->isZero() ? null : $limit->minor);
    }
}
