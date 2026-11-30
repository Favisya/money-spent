<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application\Budget;

use App\Application\Budget\BudgetStatus;
use PHPUnit\Framework\TestCase;

final class BudgetStatusTest extends TestCase
{
    public function testNearOverAndPace(): void
    {
        $calm = new BudgetStatus(1, 'Кафе', 100000, 40000, 70000);
        self::assertSame(40, $calm->percent());
        self::assertFalse($calm->isNear());
        self::assertFalse($calm->isOver());
        self::assertSame(60000, $calm->leftMinor());

        self::assertTrue((new BudgetStatus(1, 'Кафе', 100000, 85000, null))->isNear());
        self::assertTrue((new BudgetStatus(1, 'Кафе', 100000, 50000, 120000))->isNear());

        $over = new BudgetStatus(1, 'Кафе', 100000, 130000, 160000);
        self::assertTrue($over->isOver());
        self::assertFalse($over->isNear());
        self::assertSame(-30000, $over->leftMinor());
    }
}
