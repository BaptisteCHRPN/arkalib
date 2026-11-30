<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les avatars n'apparaissent qu'une fois connecté : c'est là que le crédit
 * du style Glyphs (CC BY 4.0) doit se lire.
 */
final class AppFooterTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function login(array $roles = []): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User();
        $user->setEmail('pied-de-page@example.com');
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setRoles($roles);
        $user->setIsVerified(true);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);
    }

    public static function connectedPages(): iterable
    {
        yield 'espace membre' => ['/dashboard', []];
        yield 'back-office' => ['/admin/backoffice', ['ROLE_ADMIN']];
    }

    #[DataProvider('connectedPages')]
    public function testConnectedPagesCreditTheAvatars(string $url, array $roles): void
    {
        $this->login($roles);

        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main .app-footer a[href="https://dicebear.com/"]');
        $this->assertSelectorExists('.app-footer a[href="https://creativecommons.org/licenses/by/4.0/"]');
        $this->assertSelectorTextContains('.app-footer', 'Matt Houser');
        $this->assertSelectorExists('.app-footer a[href="/legals"]');
    }
}
