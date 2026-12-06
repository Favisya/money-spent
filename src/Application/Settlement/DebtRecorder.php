<?php

declare(strict_types=1);

namespace App\Application\Settlement;

use App\Application\Participant\Counterpart;
use App\Application\Participant\Participant;
use App\Application\UserError;
use App\Domain\Money\Money;
use DateTimeImmutable;

/**
 * "The debtor owes the other participant this much", for example when one paid more for something bought together.
 * It moves the balance like a loan from the creditor and never counts as spending.
 */
final readonly class DebtRecorder
{
    public function __construct(
        private SettlementRecorder $settlements,
        private Counterpart $counterpart,
    ) {
    }

    public function record(
        Participant $debtor,
        Money $amount,
        DateTimeImmutable $date,
        ?string $note,
        string $uuid,
    ): RecordedSettlement {
        if (!$amount->isPositive()) {
            throw new UserError('Сумма долга должна быть больше нуля.');
        }

        return $this->settlements->record(
            $this->counterpart->of($debtor),
            $amount,
            $date,
            $note,
            $uuid,
            $debtor,
            SettlementKind::Debt,
        );
    }
}
