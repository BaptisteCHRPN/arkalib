<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\InstanceSettingsTrait;
use App\Tests\LegalNoticeTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les pages de compte partagent auth_base.html.twig : écran partagé, sans
 * barre de navigation ni pied de page de site.
 */
final class AuthLayoutTest extends WebTestCase
{
    use InstanceSettingsTrait;
    use LegalNoticeTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public static function accountPages(): iterable
    {
        yield 'connexion' => ['/login'];
        yield 'inscription' => ['/register'];
        yield 'mot de passe oublié' => ['/reset-password'];
        yield 'renvoi de vérification' => ['/resend/verify/email'];
    }

    #[DataProvider('accountPages')]
    public function testAccountPagesUseTheSplitScreen(string $url): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.auth-layout .auth-brand a[href="/"]');
        $this->assertSelectorExists('.auth-footer a[href*="LICENSE"]');
        $this->assertSelectorNotExists('nav.navbar');
        // Un visiteur n'a rien à quitter.
        $this->assertSelectorNotExists('a[href="/logout"]');
    }

    public function testTheTaglineDefaultsToArkalibsOwn(): void
    {
        $this->client->request('GET', '/login');

        $this->assertSelectorTextSame('.auth-brand-tagline', 'Les budgets de votre association, sans jargon comptable.');
    }

    public function testTheTaglineIsTheOneSetForTheInstance(): void
    {
        $this->instanceSettings()->setTagline('Les comptes du club, en clair.');
        $this->saveInstanceSettings();

        $this->client->request('GET', '/login');

        $this->assertSelectorTextSame('.auth-brand-tagline', 'Les comptes du club, en clair.');
    }

    public function testAMemberAskedToCompleteTheirProfileCanLogOut(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $user = new User();
        $user->setEmail('sans-prenom@example.com');
        $user->setPassword('not-checked-by-loginUser');
        $user->setIsVerified(true);
        $entityManager->persist($user);
        $entityManager->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/profil/completer');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.auth-layout');
        $this->assertSelectorExists('.auth-panel-top a[href="/logout"]');
    }

    public function testOtherPublicPagesKeepTheSiteLayout(): void
    {
        $this->publishLegalNotice();

        $this->client->request('GET', '/mentions-legales');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.auth-layout');
        $this->assertSelectorExists('header nav.navbar');
    }
}
