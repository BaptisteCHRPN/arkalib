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

    // ─── Écran 2 : identité ───

    private const IDENTITY = '/installation/identite';

    /** Relit la ligne depuis la base, pas depuis la mémoire du test. */
    private function storedSettings(): ?InstanceSettings
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID);
    }

    public function testTheIdentityScreenStartsFromTheDefaults(): void
    {
        $this->unlock();

        $this->client->request('GET', self::IDENTITY);

        $this->assertInputValueSame('instance_settings[tagline]', 'Les budgets de votre association, sans jargon comptable.');
        $this->assertSelectorExists('input[name="instance_settings[contactEmail]"]');
        $this->assertSelectorNotExists('[name="instance_settings[registrationPolicy]"]');
    }

    /**
     * L'écran enregistre la ligne, sans marquer l'instance installée : le
     * verrou reste en place jusqu'au dernier écran.
     */
    public function testTheIdentityIsSavedButTheInstanceStaysLocked(): void
    {
        $this->unlock();
        $crawler = $this->client->request('GET', self::IDENTITY);

        $this->client->submit($crawler->selectButton('Continuer')->form([
            'instance_settings[tagline]' => 'Les comptes du quartier, en clair.',
            'instance_settings[contactEmail]' => 'contact@lilas.example',
        ]));

        $this->assertResponseRedirects('/installation/administrateur');
        $settings = $this->storedSettings();
        $this->assertSame('Les comptes du quartier, en clair.', $settings->getTagline());
        $this->assertSame('contact@lilas.example', $settings->getContactEmail());
        $this->assertFalse($settings->isInstalled());

        $this->client->request('GET', '/login');
        $this->assertResponseRedirects('/installation');
    }

    public function testAnInvalidIdentitySavesNothing(): void
    {
        $this->unlock();
        $crawler = $this->client->request('GET', self::IDENTITY);

        $this->client->submit($crawler->selectButton('Continuer')->form([
            'instance_settings[contactEmail]' => 'pas-une-adresse',
        ]));

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Cette adresse e-mail n\'est pas valide.');
        $this->assertNull($this->storedSettings());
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
