<?php

namespace App\Tests\Controller;

use App\Entity\LegalNotice;
use App\Entity\User;
use App\Repository\AdminActionLogRepository;
use App\Tests\InstanceSettingsTrait;
use App\Tests\LegalNoticeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminLegalNoticeControllerTest extends WebTestCase
{
    use InstanceSettingsTrait;
    use LegalNoticeTrait;

    private const URL = '/admin/mentions-legales';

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
    private function storedNotice(): ?LegalNotice
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->find(LegalNotice::class, LegalNotice::SINGLETON_ID);
    }

    private function submit(string $content): void
    {
        $crawler = $this->client->request('GET', self::URL);
        $this->client->submit($crawler->selectButton('Enregistrer les mentions légales')->form([
            'legal_notice[content]' => $content,
        ]));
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

    public function testTheFirstVisitOffersAModelWithoutSavingIt(): void
    {
        $this->instanceSettings()->setContactEmail('contact@lilas.example');
        $this->saveInstanceSettings();
        $this->loginAsAdmin();

        $crawler = $this->client->request('GET', self::URL);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.legal-notice-status', 'Rien n\'est encore publié');
        $model = $crawler->filter('textarea[name="legal_notice[content]"]')->text();
        $this->assertStringContainsString('## Éditeur', $model);
        $this->assertStringContainsString('## Hébergement', $model);
        $this->assertStringContainsString('contact@lilas.example', $model, 'l\'e-mail de contact réglé est repris');
        $this->assertNull($this->storedNotice(), 'ouvrir la page n\'enregistre rien');
    }

    public function testSavingPublishesTheText(): void
    {
        $this->loginAsAdmin();

        $this->submit("## Éditeur\n\nAssociation Les Lilas");

        $this->assertResponseRedirects(self::URL, 303);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'sont publiées');
        $this->assertSame("## Éditeur\n\nAssociation Les Lilas", $this->storedNotice()->getContent());

        $this->client->request('GET', '/mentions-legales');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.legal-notice', 'Association Les Lilas');
    }

    public function testEmptyingTheTextUnpublishesThePage(): void
    {
        $this->publishLegalNotice();
        $this->loginAsAdmin();

        $this->submit('');

        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', 'ne sont plus publiées');
        $this->assertSame('', $this->storedNotice()->getContent());

        $this->client->request('GET', '/mentions-legales');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testSavingIsRecordedInTheAdminLogUnderAReadableLabel(): void
    {
        $this->loginAsAdmin();

        $this->submit('Association Les Lilas');

        $logs = static::getContainer()->get(AdminActionLogRepository::class)->findRecent();
        $this->assertCount(1, $logs);
        $this->assertSame('Modifier les mentions légales', $logs[0]->getAction());
    }

    public function testTheBackOfficeLinksToTheEditorAndRaisesAMissingNotice(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorExists('a[href="' . self::URL . '"]');
        $this->assertSelectorTextContains('main', 'Mentions légales non publiées');
    }

    public function testTheBackOfficeStopsRaisingItOncePublished(): void
    {
        $this->publishLegalNotice();
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorTextNotContains('main', 'Mentions légales non publiées');
    }
}
