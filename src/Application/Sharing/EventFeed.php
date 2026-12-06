<?php

declare(strict_types=1);

namespace App\Application\Sharing;

use App\Application\Settlement\SettlementView;
use App\Bot\View\MoneyFormatter;
use App\Infrastructure\Persistence\ExpenseRepository;
use App\Infrastructure\Persistence\LedgerEntryRepository;
use App\Infrastructure\Persistence\SettlementRepository;
use DateTimeImmutable;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * New expenses, transfers and debts for desktop notifications: everything recorded since the cursor where someone
 * else paid.
 * The first call only hands out a cursor, so opening the app never floods old entries.
 * Texts follow the current language; seeded category titles are translated, participant names never.
 */
final readonly class EventFeed
{
    private const int LIMIT = 20;

    public function __construct(
        private ExpenseRepository $expenses,
        private SettlementRepository $settlements,
        private LedgerEntryRepository $entries,
        private MoneyFormatter $money,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{cursor: DateTimeImmutable, events: list<LedgerEvent>}
     */
    public function since(?DateTimeImmutable $after, ?int $meId): array
    {
        $now = $this->entries->now();

        if ($after === null || $after > $now) {
            return ['cursor' => $now, 'events' => []];
        }

        $events = [];

        foreach ($this->expenses->createdBetween($after, $now, self::LIMIT) as $expense) {
            if ($expense->payerId === $meId) {
                continue;
            }

            $events[] = new LedgerEvent(
                'e' . $expense->id,
                sprintf('%s: %s', $expense->payerName, $this->money->format($expense->amount)),
                $this->translator->trans($expense->categoryTitle)
                . ($expense->note === null ? '' : ' · ' . $expense->note),
            );
        }

        foreach ($this->settlements->createdBetween($after, $now, self::LIMIT) as $settlement) {
            if ($settlement->fromId === $meId) {
                continue;
            }

            $events[] = $settlement->isDebt() ? $this->debtEvent($settlement) : new LedgerEvent(
                's' . $settlement->id,
                $this->translator->trans('%name% перевод(ит) %amount%', [
                    '%name%'   => $settlement->fromName,
                    '%amount%' => $this->money->format($settlement->amount),
                ]),
                '→ ' . $settlement->toName . ($settlement->note === null ? '' : ' · ' . $settlement->note),
            );
        }

        return ['cursor' => $now, 'events' => $events];
    }

    /**
     * A debt is stored as money the creditor handed to the debtor, so the names swap places here.
     */
    private function debtEvent(SettlementView $debt): LedgerEvent
    {
        return new LedgerEvent(
            's' . $debt->id,
            $this->translator->trans('%debtor% должен(на) %creditor% %amount%', [
                '%debtor%'   => $debt->toName,
                '%creditor%' => $debt->fromName,
                '%amount%'   => $this->money->format($debt->amount),
            ]),
            $this->translator->trans('Долг') . ($debt->note === null ? '' : ' · ' . $debt->note),
        );
    }
}
