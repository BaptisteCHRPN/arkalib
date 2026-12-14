<?php

namespace App\Tests\Service;

use App\Entity\Budget;
use App\Model\BudgetBalance;
use App\Service\BudgetBalanceCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Trésorerie théorique = solde de départ + encaissements − décaissements.
 *
 * Simple TestCase, sans base : le calcul ne lit que le budget et un
 * BudgetBalance déjà calculé, qu'on construit à la main (montants en centimes).
 */
final class TheoreticalTreasuryTest extends TestCase
{
    public function testWithoutOpeningBalanceNothingCanBeSaid(): void
    {
        $budget = new Budget();

        $this->assertNull(BudgetBalanceCalculator::theoreticalTreasury($budget, new BudgetBalance(100000, 30000, 0, 0)));
    }

    public function testOpeningBalancePlusCashInMinusCashOut(): void
    {
        $budget = (new Budget())->setOpeningBalance('3800.50');

        // 3 800,50 + 1 000 − 300 = 4 500,50 €
        $this->assertSame(450050, BudgetBalanceCalculator::theoreticalTreasury($budget, new BudgetBalance(100000, 30000, 0, 0)));
    }

    /**
     * Une réaffectation se décide entre budgets : aucun argent ne bouge sur
     * le compte bancaire, elle ne doit donc pas changer la trésorerie.
     */
    public function testReallocationsDoNotMoveTheBankAccount(): void
    {
        $budget = (new Budget())->setOpeningBalance('500.00');

        $this->assertSame(150000, BudgetBalanceCalculator::theoreticalTreasury($budget, new BudgetBalance(100000, 0, 20000, 80000)));
    }

    public function testAnOverdraftAtTheStartIsKept(): void
    {
        $budget = (new Budget())->setOpeningBalance('-120.00');

        $this->assertSame(-2000, BudgetBalanceCalculator::theoreticalTreasury($budget, new BudgetBalance(10000, 0, 0, 0)));
    }

    /**
     * Un solde de départ à zéro est une information, pas une absence.
     */
    public function testAZeroOpeningBalanceIsNotMissing(): void
    {
        $budget = (new Budget())->setOpeningBalance('0.00');

        $this->assertSame(10000, BudgetBalanceCalculator::theoreticalTreasury($budget, new BudgetBalance(10000, 0, 0, 0)));
    }
}
