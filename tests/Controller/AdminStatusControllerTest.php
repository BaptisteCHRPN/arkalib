<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Repository\AdminActionLogRepository;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * « État de l'instance » : les prérequis de l'assistant relus à la demande,
 * et l'e-mail de test que le récapitulatif de l'installation promet.
 */
final class AdminStatusControllerTest extends WebTestCase
{
    use InstanceSettingsTrait;

    private const URL = '/admin/etat';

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

    private function loginAsAdmin(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));
    }

    /** Relit la ligne depuis la base, pas depuis la mémoire du test. */
    private function storedSettings(): InstanceSettings
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID);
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

    public function testAMemberCannotSendATestEmail(): void
    {
        $this->client->loginUser($this->createUser('membre@example.com'));

        $this->client->request('POST', self::URL . '/email-de-test');

        $this->assertResponseStatusCodeSame(403);
        $this->assertEmailCount(0);
    }

    public function testThePageListsTheServerChecks(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(5, '.requirement');
        $this->assertSelectorTextContains('.requirement-passed:nth-child(4)', 'Base de données joignable');
    }

    public function testATestEmailNeverSentIsSaid(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', self::URL);

        $this->assertSelectorTextContains('.test-email-status', 'jamais envoyé');
    }

    public function testTheButtonSendsTheTestEmailToTheAdminWhoClicks(): void
    {
        $this->instanceSettings()->setSenderEmail('compta@lilas.example');
        $this->saveInstanceSettings();
        $this->loginAsAdmin();

        $crawler = $this->client->request('GET', self::URL);
        $this->client->submit($crawler->selectButton('Envoyer un e-mail de test')->form());

        $this->assertResponseRedirects(self::URL, 303);
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertEmailAddressContains($email, 'To', 'admin@example.com');
        $this->assertEmailAddressContains($email, 'From', 'compta@lilas.example');
        $this->assertNotNull($this->storedSettings()->getTestEmailSentAt());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'E-mail de test envoyé à admin@example.com');
        $this->assertSelectorTextContains('.test-email-status', 'parti le');
    }

    public function testAnExpiredFormSendsNothing(): void
    {
        $this->loginAsAdmin();

        $this->client->request('POST', self::URL . '/email-de-test', ['_token' => 'périmé']);

        $this->assertResponseRedirects(self::URL, 303);
        $this->assertEmailCount(0);
        $this->assertNull($this->storedSettings()->getTestEmailSentAt());
    }

    public function testSendingIsRecordedInTheAdminLogUnderAReadableLabel(): void
    {
        $this->loginAsAdmin();

        $crawler = $this->client->request('GET', self::URL);
        $this->client->submit($crawler->selectButton('Envoyer un e-mail de test')->form());

        $logs = static::getContainer()->get(AdminActionLogRepository::class)->findRecent();
        $this->assertCount(1, $logs);
        $this->assertSame('Envoyer un e-mail de test', $logs[0]->getAction());
    }

    public function testTheBackOfficeLinksToTheStatusPage(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorExists('a[href="' . self::URL . '"]');
    }

    /** Le récapitulatif de l'installation renvoie ici : le tableau de bord aussi. */
    public function testTheBackOfficeRaisesATestEmailNeverSent(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorTextContains('main', 'Aucun e-mail de test envoyé');
        $this->assertSelectorNotExists('.attention-good');
    }

    public function testTheBackOfficeStopsRaisingItOnceSent(): void
    {
        $this->instanceSettings()->markTestEmailSent();
        $this->saveInstanceSettings();
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorTextNotContains('main', 'Aucun e-mail de test envoyé');
    }
}
