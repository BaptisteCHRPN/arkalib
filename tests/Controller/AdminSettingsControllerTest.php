<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\RegistrationPolicy;
use App\Repository\AdminActionLogRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminSettingsControllerTest extends WebTestCase
{
    private const URL = '/admin/parametres';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function createUser(string $email, array $roles = []): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setRoles($roles);
        $user->setIsVerified(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function loginAsAdmin(): User
    {
        $admin = $this->createUser('admin@example.com', ['ROLE_ADMIN']);
        $this->client->loginUser($admin);

        return $admin;
    }

    /** Relit la ligne depuis la base, pas depuis la mémoire du test. */
    private function storedSettings(): ?InstanceSettings
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID);
    }

    private function submit(array $values): void
    {
        $crawler = $this->client->request('GET', self::URL);
        $this->client->submit($crawler->selectButton('Enregistrer les paramètres')->form($values));
    }

    public function testAVisitorIsSentToTheLoginPage(): void
    {
        $this->client->request('GET', self::URL);

        $this->assertResponseRedirects('/login');
    }

    public function testAMemberWhoIsNotAdminIsRefused(): void
    {
        $this->client->loginUser($this->createUser('membre@example.com'));

        $this->client->request('GET', self::URL);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testTheFormStartsFromTheDefaults(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertResponseIsSuccessful();
        $this->assertInputValueSame('instance_settings[tagline]', 'Les budgets de votre association, sans jargon comptable.');
        $this->assertSelectorExists('input[name="instance_settings[registrationPolicy]"][value="open"][checked]');
        $this->assertSelectorExists('input[name="instance_settings[emailVerificationRequired]"][checked]');
    }

    /**
     * Le nom reste celui d'Arkalib : on ne rebaptise pas le logiciel.
     * Le fuseau horaire est reporté, faute d'être appliqué aux dates.
     */
    public function testTheNameAndTheTimezoneAreNotSettable(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertSelectorNotExists('[name="instance_settings[name]"]');
        $this->assertSelectorNotExists('[name="instance_settings[timezone]"]');
    }

    /**
     * Deux sortes d'administrateurs coexistent : ceux de l'instance (le
     * back-office) et ceux de chaque association. Le réglage vise les premiers,
     * la page doit le dire sans ambiguïté.
     */
    public function testOrganizationCreationNamesTheInstanceAdministrators(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertSelectorTextContains('form', 'Les administrateurs de l\'instance uniquement');
        $this->assertSelectorTextContains('form', 'pas les administrateurs d\'une association');
    }

    /**
     * Provisoire : à retirer au bloc 2, quand les politiques seront appliquées.
     */
    public function testThePageWarnsThatAccessPoliciesAreNotAppliedYet(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertSelectorTextContains('.alert-warning', 'pas encore appliquée');
    }

    public function testSavingStoresTheSettings(): void
    {
        $this->loginAsAdmin();

        $this->submit([
            'instance_settings[tagline]' => 'Les comptes du quartier, en clair.',
            'instance_settings[contactEmail]' => 'contact@lilas.example',
            'instance_settings[registrationPolicy]' => 'invitation',
            'instance_settings[emailVerificationRequired]' => false,
            'instance_settings[organizationCreationPolicy]' => 'instance_admins',
            'instance_settings[senderName]' => 'Les Lilas',
            'instance_settings[senderEmail]' => 'noreply@lilas.example',
        ]);

        $this->assertResponseRedirects(self::URL, 303);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Les paramètres ont été enregistrés.');

        $settings = $this->storedSettings();
        $this->assertNotNull($settings, 'le premier enregistrement crée la ligne');
        $this->assertSame('Les comptes du quartier, en clair.', $settings->getTagline());
        $this->assertSame('contact@lilas.example', $settings->getContactEmail());
        $this->assertSame(RegistrationPolicy::INVITATION, $settings->getRegistrationPolicy());
        $this->assertFalse($settings->isEmailVerificationRequired());
        $this->assertSame(OrganizationCreationPolicy::INSTANCE_ADMINS, $settings->getOrganizationCreationPolicy());
        $this->assertSame('Les Lilas', $settings->getSenderName());
        $this->assertSame('noreply@lilas.example', $settings->getSenderEmail());
    }

    /**
     * Modifier les réglages ne doit pas toucher à la date d'installation :
     * c'est elle qui dira, au bloc 3, que l'assistant n'a plus lieu d'être.
     */
    public function testSavingAgainUpdatesTheSameRowAndKeepsTheInstallationDate(): void
    {
        $existing = (new InstanceSettings())->markAsInstalled();
        $installedAt = $existing->getInstalledAt();
        $this->entityManager->persist($existing);
        $this->entityManager->flush();
        $this->loginAsAdmin();

        $this->submit(['instance_settings[tagline]' => 'Nouveau slogan.']);

        $this->assertResponseRedirects(self::URL, 303);
        $settings = $this->storedSettings();
        $this->assertSame('Nouveau slogan.', $settings->getTagline());
        // À la seconde près : la base ne garde pas les microsecondes.
        $this->assertSame($installedAt->format('Y-m-d H:i:s'), $settings->getInstalledAt()?->format('Y-m-d H:i:s'));
    }

    public function testEmptyOptionalFieldsAreStoredAsNull(): void
    {
        $this->loginAsAdmin();

        $this->submit([
            'instance_settings[contactEmail]' => '',
            'instance_settings[senderName]' => '',
            'instance_settings[senderEmail]' => '',
        ]);

        $settings = $this->storedSettings();
        $this->assertNull($settings->getContactEmail());
        $this->assertNull($settings->getSenderName(), 'vide : on garde MAILER_FROM_NAME');
        $this->assertNull($settings->getSenderEmail());
    }

    public function testAnInvalidFormSavesNothing(): void
    {
        $this->loginAsAdmin();

        $this->submit([
            'instance_settings[tagline]' => '',
            'instance_settings[contactEmail]' => 'pas-une-adresse',
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('form', 'Le slogan ne peut pas être vide.');
        $this->assertSelectorTextContains('form', 'Cette adresse e-mail n\'est pas valide.');
        $this->assertNull($this->storedSettings());
    }

    public function testSavingIsRecordedInTheAdminLogUnderAReadableLabel(): void
    {
        $this->loginAsAdmin();

        $this->submit(['instance_settings[tagline]' => 'Les comptes du quartier, en clair.']);

        $logs = static::getContainer()->get(AdminActionLogRepository::class)->findRecent();
        $this->assertCount(1, $logs);
        $this->assertSame('Modifier les paramètres de l\'instance', $logs[0]->getAction());
    }

    public function testTheBackOfficeHomeLinksToTheSettings(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorExists('a[href="' . self::URL . '"]');
    }
}
