<?php

declare(strict_types=1);

namespace App\Application\Settlement;

/**
 * A transfer is money one participant sent the other. A debt is stored the same way as money the creditor handed
 * to the debtor, so the balance needs no special case; only how the row is shown differs.
 */
enum SettlementKind: string
{
    case Transfer = 'transfer';
    case Debt     = 'debt';
}
