<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\RegistrationPolicy;
use App\Service\InstallationToken;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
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

    // ─── Écran 3 : premier administrateur ───

    private const ADMIN = '/installation/administrateur';

    private function submitAdmin(array $values): void
    {
        $crawler = $this->client->request('GET', self::ADMIN);
        $this->client->submit($crawler->selectButton('Créer le compte')->form(array_merge([
            'installation_admin[email]' => 'admin@lilas.example',
            'installation_admin[firstname]' => 'Marie',
            'installation_admin[plainPassword][first]' => 'un-mot-de-passe-solide',
            'installation_admin[plainPassword][second]' => 'un-mot-de-passe-solide',
        ], $values)));
    }

    private function account(string $email): ?User
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testTheFirstAdminIsCreatedVerifiedWithTheirFirstname(): void
    {
        $this->unlock();

        $this->submitAdmin([]);

        $this->assertResponseRedirects('/installation/acces');
        $admin = $this->account('admin@lilas.example');
        $this->assertContains('ROLE_ADMIN', $admin->getRoles());
        $this->assertTrue($admin->isVerified());
        $this->assertSame('Marie', $admin->getFirstname());
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($admin, 'un-mot-de-passe-solide'));
        // L'installation n'est pas finie : toujours verrouillée.
        $this->client->request('GET', '/login');
        $this->assertResponseRedirects('/installation');
    }

    /** 12 caractères : ce compte a la main sur tout le back-office. */
    public function testAPasswordShorterThanTwelveCharactersIsRefused(): void
    {
        $this->unlock();

        $this->submitAdmin([
            'installation_admin[plainPassword][first]' => 'onze-caract',
            'installation_admin[plainPassword][second]' => 'onze-caract',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'au moins 12 caractères');
        $this->assertNull($this->account('admin@lilas.example'));
    }

    public function testTheTwoPasswordsMustMatch(): void
    {
        $this->unlock();

        $this->submitAdmin(['installation_admin[plainPassword][second]' => 'un-autre-mot-de-passe']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Les deux mots de passe ne correspondent pas.');
    }

    public function testAFirstnameIsRequired(): void
    {
        $this->unlock();

        $this->submitAdmin(['installation_admin[firstname]' => '']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Saisissez votre prénom.');
    }

    public function testAnAddressAlreadyTakenIsRefused(): void
    {
        $this->unlock();
        $member = (new User())->setEmail('admin@lilas.example')->setPassword('x')->setFirstname('Paul');
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($member);
        $entityManager->flush();

        $this->submitAdmin([]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Un compte existe déjà avec l\'adresse admin@lilas.example.');
    }

    /** Revenir en arrière ne crée pas un second administrateur. */
    public function testOnceCreatedTheAdminIsNotAskedAgain(): void
    {
        $this->unlock();
        $this->submitAdmin([]);

        $this->client->request('GET', self::ADMIN);

        $this->assertSelectorNotExists('form');
        $this->assertSelectorTextContains('main', 'admin@lilas.example');
        $this->assertSelectorExists('a[href="/installation/acces"]');
    }

    // ─── Écran 4 : politique d'accès ───

    private const ACCESS = '/installation/acces';

    public function testTheAccessScreenStartsFromTheDefaults(): void
    {
        $this->unlock();

        $this->client->request('GET', self::ACCESS);

        $this->assertSelectorExists('input[name="instance_settings[registrationPolicy]"][value="open"][checked]');
        $this->assertSelectorExists('input[name="instance_settings[emailVerificationRequired]"][checked]');
        $this->assertSelectorExists('input[name="instance_settings[organizationCreationPolicy]"][value="everyone"][checked]');
        $this->assertSelectorNotExists('[name="instance_settings[tagline]"]');
    }

    public function testTheAccessPolicyIsSavedButTheInstanceStaysLocked(): void
    {
        $this->unlock();
        $crawler = $this->client->request('GET', self::ACCESS);

        $this->client->submit($crawler->selectButton('Continuer')->form([
            'instance_settings[registrationPolicy]' => 'invitation',
            'instance_settings[emailVerificationRequired]' => false,
            'instance_settings[organizationCreationPolicy]' => 'instance_admins',
        ]));

        $this->assertResponseRedirects('/installation/emails');
        $settings = $this->storedSettings();
        $this->assertSame(RegistrationPolicy::INVITATION, $settings->getRegistrationPolicy());
        $this->assertFalse($settings->isEmailVerificationRequired());
        $this->assertSame(OrganizationCreationPolicy::INSTANCE_ADMINS, $settings->getOrganizationCreationPolicy());
        $this->assertFalse($settings->isInstalled());
    }

    // ─── Écran 5 : e-mails ───

    private const EMAILS = '/installation/emails';

    private function submitEmails(string $button): void
    {
        $crawler = $this->client->request('GET', self::EMAILS);
        $this->client->submit($crawler->selectButton($button)->form([
            'instance_settings[senderName]' => 'Les Lilas',
            'instance_settings[senderEmail]' => 'compta@lilas.example',
        ]));
    }

    public function testContinueSavesTheSender(): void
    {
        $this->unlock();

        $this->submitEmails('Continuer');

        $this->assertResponseRedirects('/installation/recapitulatif');
        $this->assertEmailCount(0);
        $settings = $this->storedSettings();
        $this->assertSame('Les Lilas', $settings->getSenderName());
        $this->assertSame('compta@lilas.example', $settings->getSenderEmail());
        $this->assertNull($settings->getTestEmailSentAt());
    }

    /**
     * Le test part vers l'administrateur créé à l'écran 3, avec l'expéditeur
     * tel qu'il vient d'être saisi : il est enregistré avant l'envoi.
     */
    public function testTheTestEmailGoesToTheAdminFromTheSenderJustEntered(): void
    {
        $this->unlock();
        $this->submitAdmin([]);

        $this->submitEmails('Envoyer un e-mail de test');

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', 'admin@lilas.example');
        $this->assertEmailAddressContains($email, 'From', 'compta@lilas.example');
        $this->assertNotNull($this->storedSettings()->getTestEmailSentAt());

        $this->assertResponseRedirects(self::EMAILS);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'E-mail de test envoyé à admin@lilas.example');
    }

    public function testWithoutAnAdminThereIsNobodyToSendTheTestTo(): void
    {
        $this->unlock();

        $this->client->request('GET', self::EMAILS);

        $this->assertSelectorNotExists('button[value="test"]');
        $this->assertSelectorTextContains('main', 'Créez d\'abord le compte administrateur');
    }

    public function testAnInvalidSenderIsNeitherSavedNorTried(): void
    {
        $this->unlock();
        $this->submitAdmin([]);
        $crawler = $this->client->request('GET', self::EMAILS);

        $this->client->submit($crawler->selectButton('Envoyer un e-mail de test')->form([
            'instance_settings[senderEmail]' => 'pas-une-adresse',
        ]));

        $this->assertResponseStatusCodeSame(422);
        $this->assertEmailCount(0);
        // Rien d'enregistré : la ligne n'existe même pas encore ici.
        $this->assertNull($this->storedSettings()?->getSenderEmail());
    }

    // ─── Récapitulatif et verrouillage ───

    private const SUMMARY = '/installation/recapitulatif';

    private function finish(): void
    {
        $crawler = $this->client->request('GET', self::SUMMARY);
        $this->client->submit($crawler->selectButton('Terminer l\'installation')->form());
    }

    public function testTheSummaryShowsTheChoices(): void
    {
        $this->unlock();
        $this->submitAdmin([]);

        $this->client->request('GET', self::SUMMARY);

        $this->assertSelectorTextContains('main', 'Les budgets de votre association, sans jargon comptable.');
        $this->assertSelectorTextContains('main', 'admin@lilas.example');
        $this->assertSelectorTextContains('main', 'Ouvertes à tous');
        $this->assertSelectorTextContains('main', 'Tous les membres');
        // Un e-mail de test jamais envoyé se signale, sans bloquer.
        $this->assertSelectorTextContains('main', 'Aucun e-mail de test n\'a été envoyé');
    }

    /** Sans administrateur, verrouiller fermerait l'instance à tout le monde. */
    public function testItCannotBeFinishedWithoutAnAdmin(): void
    {
        $this->unlock();

        $this->client->request('GET', self::SUMMARY);

        $this->assertSelectorNotExists('form');
        $this->assertSelectorExists('a[href="' . self::ADMIN . '"]');
    }

    public function testFinishingLocksTheWizardAndOpensTheInstance(): void
    {
        $this->unlock();
        $this->submitAdmin([]);

        $this->finish();

        $this->assertResponseRedirects('/login');
        $this->assertTrue($this->storedSettings()->isInstalled());
        $this->assertFalse($this->token->exists(), 'le jeton est détruit');

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Installation terminée');

        $this->client->request('GET', '/installation');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAForgedFinishIsRefused(): void
    {
        $this->unlock();
        $this->submitAdmin([]);

        $this->client->request('POST', self::SUMMARY, ['_token' => 'faux']);

        $this->assertResponseStatusCodeSame(403);
        $this->assertFalse($this->storedSettings()?->isInstalled() ?? false);
    }

    /**
     * Toute l'installation, comme une vraie personne : jeton, cinq écrans,
     * verrouillage, puis connexion avec le compte créé.
     */
    public function testAWholeInstallationEndsWithTheAdminLoggedIn(): void
    {
        $this->unlock();
        $this->client->followRedirect();

        $crawler = $this->client->request('GET', self::IDENTITY);
        $this->client->submit($crawler->selectButton('Continuer')->form([
            'instance_settings[tagline]' => 'Les comptes du quartier, en clair.',
        ]));
        $this->submitAdmin([]);
        $crawler = $this->client->request('GET', self::ACCESS);
        $this->client->submit($crawler->selectButton('Continuer')->form());
        $this->submitEmails('Envoyer un e-mail de test');
        $this->submitEmails('Continuer');
        $this->finish();

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Se connecter')->form([
            'email' => 'admin@lilas.example',
            'password' => 'un-mot-de-passe-solide',
        ]));

        $this->assertResponseRedirects('/dashboard');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $settings = $this->storedSettings();
        $this->assertSame('Les comptes du quartier, en clair.', $settings->getTagline());
        $this->assertNotNull($settings->getTestEmailSentAt());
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
