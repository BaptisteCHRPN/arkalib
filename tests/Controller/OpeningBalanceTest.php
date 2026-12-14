<?php

namespace App\Tests\Controller;

use App\Entity\Budget;
use App\Enum\OrganizationRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Le solde de départ saisi depuis la carte « Trésorerie » de la page Prévu
 * vs Réel. Scénario commun : la Fête a reçu 1 000 € de dons, dont 800 €
 * réaffectés au Chauffage.
 */
final class OpeningBalanceTest extends WebTestCase
{
    use RevenueProtectionScenarioTrait;

    private const PAGE = '/budget-realise/asso-protection-recettes/fete-protection';
    private const ACTION = '/budget/asso-protection-recettes/fete-protection/solde-depart';

    public function testTreasurerFillsTheOpeningBalanceFromTheTreasuryCard(): void
    {
        $client = static::createClient();
        $scenario = $this->reallocatedIncomeScenario();
        $this->startRequestsAs($client, $scenario['treasurer']);

        $crawler = $client->request('GET', self::PAGE);
        $client->submit($crawler->filter('[data-opening-balance-form]')->form([
            'opening_balance' => '500,00',
        ]));

        $this->assertResponseRedirects(self::PAGE, 303);
        $crawler = $client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Le solde de départ a été enregistré.');
        // 500 € + 1 000 € de dons ; la réaffectation ne sort pas du compte.
        $this->assertSame('1 500,00 €', $this->normalizedText($crawler->filter('[data-treasury-amount]')->text()));
    }

    public function testAnEmptyFieldClearsTheOpeningBalance(): void
    {
        $client = static::createClient();
        $scenario = $this->reallocatedIncomeScenario();
        $scenario['source']->setOpeningBalance('500.00');
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $token = $this->loginWithCsrfToken($client, $scenario['treasurer'], 'opening-balance' . $scenario['source']->getId());

        $client->request('POST', self::ACTION, ['_token' => $token, 'opening_balance' => '']);

        $this->assertResponseRedirects(self::PAGE, 303);
        $this->assertNull($this->reloadBudget($scenario['source'])->getOpeningBalance());
    }

    public function testAnAmountThatIsNotOneIsRefused(): void
    {
        $client = static::createClient();
        $scenario = $this->reallocatedIncomeScenario();
        $token = $this->loginWithCsrfToken($client, $scenario['treasurer'], 'opening-balance' . $scenario['source']->getId());

        $client->request('POST', self::ACTION, ['_token' => $token, 'opening_balance' => 'beaucoup']);
        $client->followRedirect();

        $this->assertSelectorTextContains('.alert-danger', 'Le solde de départ doit être un montant');
        $this->assertNull($this->reloadBudget($scenario['source'])->getOpeningBalance());
    }

    public function testAClosedBudgetKeepsItsOpeningBalance(): void
    {
        $client = static::createClient();
        $scenario = $this->reallocatedIncomeScenario();
        $scenario['source']->setIsClosed(true);
        static::getContainer()->get(EntityManagerInterface::class)->flush();
        $token = $this->loginWithCsrfToken($client, $scenario['treasurer'], 'opening-balance' . $scenario['source']->getId());

        $crawler = $client->request('GET', self::PAGE);
        $this->assertCount(0, $crawler->filter('[data-opening-balance-form]'));

        $client->request('POST', self::ACTION, ['_token' => $token, 'opening_balance' => '500']);
        $client->followRedirect();

        $this->assertSelectorTextContains('.alert-danger', 'Ce budget est clôturé');
        $this->assertNull($this->reloadBudget($scenario['source'])->getOpeningBalance());
    }

    /**
     * Un lecteur voit la carte, sans formulaire, et ne peut rien enregistrer.
     */
    public function testAReaderCannotChangeTheOpeningBalance(): void
    {
        $client = static::createClient();
        $scenario = $this->reallocatedIncomeScenario();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $reader = $this->scenarioUser('lecteur-solde@example.com');
        $scenario['organization']->addUser($reader, OrganizationRole::READER);
        $em->persist($reader);
        $em->flush();
        $token = $this->loginWithCsrfToken($client, $reader, 'opening-balance' . $scenario['source']->getId());

        $crawler = $client->request('GET', self::PAGE);
        $this->assertCount(0, $crawler->filter('[data-opening-balance-form]'));
        $this->assertSelectorTextContains('[data-treasury-missing]', "n'a pas encore été renseigné");

        $client->request('POST', self::ACTION, ['_token' => $token, 'opening_balance' => '500']);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->reloadBudget($scenario['source'])->getOpeningBalance());
    }

    private function reloadBudget(Budget $budget): Budget
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(Budget::class, $budget->getId());
    }

    /** Espaces insécables du number_format français → espaces ordinaires. */
    private function normalizedText(string $text): string
    {
        return trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text));
    }
}
