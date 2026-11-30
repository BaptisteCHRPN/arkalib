<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Service\InstallationToken;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * L'assistant d'installation, écran par écran, sur une instance pas encore
 * installée : la ligne semée est supprimée dans la transaction du test.
 */
final class InstallationWizardTest extends WebTestCase
{
    use InstanceSettingsTrait;

    private const REQUIREMENTS = '/installation/prerequis';

    private KernelBrowser $client;
    private InstallationToken $token;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->token = static::getContainer()->get(InstallationToken::class);
        $this->removeInstanceSettings();
    }

    protected function tearDown(): void
    {
        $this->token->destroy();
        parent::tearDown();
    }

    private function submitToken(string $value): void
    {
        $crawler = $this->client->request('GET', '/installation');
        $this->client->submit($crawler->selectButton('Continuer')->form([
            'installation_token[token]' => $value,
        ]));
    }

    /** Le parcours normal : le jeton de la commande ouvre l'assistant. */
    private function unlock(): void
    {
        $this->submitToken($this->token->generate());
    }

    // ─── Écran du jeton ───

    public function testWithoutATokenTheWizardSaysWhichCommandToRun(): void
    {
        $this->client->request('GET', '/installation');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'php bin/console arkalib:install');
        $this->assertSelectorNotExists('form');
    }

    public function testWithATokenTheWizardAsksForIt(): void
    {
        $this->token->generate();

        $this->client->request('GET', '/installation');

        $this->assertSelectorExists('input[name="installation_token[token]"]');
    }

    public function testAWrongTokenIsRefused(): void
    {
        $this->token->generate();

        $this->submitToken('pas-le-bon');

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Ce jeton ne correspond pas');
    }

    public function testTheRightTokenOpensTheWizard(): void
    {
        $this->unlock();

        $this->assertResponseRedirects(self::REQUIREMENTS);
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }

    /** Une fois le jeton saisi, revenir sur /installation mène à la suite. */
    public function testAnUnlockedVisitorIsNotAskedAgain(): void
    {
        $this->unlock();

        $this->client->request('GET', '/installation');

        $this->assertResponseRedirects(self::REQUIREMENTS);
    }

    // ─── Écran 1 : prérequis ───

    public function testTheRequirementsScreenListsEveryCheck(): void
    {
        $this->unlock();
        $this->client->followRedirect();

        $this->assertSelectorCount(5, '.requirement');
        // La base de test répond : cette ligne au moins est verte.
        $this->assertSelectorTextContains('.requirement-passed:nth-child(4)', 'Base de données joignable');
    }

    /**
     * « Continuer » si et seulement si rien n'est en rouge. Le résultat réel
     * dépend de la base de test (créée par schema:create, sans migrations) :
     * on vérifie la règle, pas un état du poste.
     */
    public function testContinueIsOfferedOnlyWhenEverythingPasses(): void
    {
        $this->unlock();
        $crawler = $this->client->followRedirect();

        $anyFailure = $crawler->filter('.requirement-failed')->count() > 0;
        $continue = $crawler->filter('a[href="/installation/identite"]')->count() > 0;

        $this->assertSame(!$anyFailure, $continue);
        $this->assertSame($anyFailure, $crawler->selectLink('Vérifier à nouveau')->count() > 0);
    }

    // ─── Les écrans suivants ───

    public function testTheNextScreensRequireTheToken(): void
    {
        $this->token->generate();

        $this->client->request('GET', self::REQUIREMENTS);

        $this->assertResponseRedirects('/installation');
    }

    /** Relancer la commande invalide le jeton déjà saisi. */
    public function testANewTokenLocksOutThePreviousOne(): void
    {
        $this->unlock();
        $this->token->generate();

        $this->client->request('GET', self::REQUIREMENTS);

        $this->assertResponseRedirects('/installation');
    }

    public function testOnceInstalledTheScreensNoLongerExist(): void
    {
        $this->unlock();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist((new InstanceSettings())->markAsInstalled());
        $entityManager->flush();

        $this->client->request('GET', self::REQUIREMENTS);

        $this->assertResponseStatusCodeSame(404);
    }
}
