<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Le formulaire de connexion est écrit à la main : rien ne relie ses noms de
 * champs (`email`, `password`, `_csrf_token`, `_remember_me`) à ceux que lit
 * EmailAuthenticator, sinon ces tests. Ils soumettent le vrai formulaire, comme
 * un navigateur, au lieu d'appeler `loginUser()` qui contournerait la page.
 */
final class LoginTest extends WebTestCase
{
    private const EMAIL = 'connexion@example.com';
    private const PASSWORD = 'MotDePasse-Correct-42';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $container = static::getContainer();
        $user = new User();
        $user->setEmail(self::EMAIL);
        $user->setPassword($container->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $user->setIsVerified(true);
        // Sans prénom, le subscriber de complétion de profil détournerait la
        // redirection vers /profil/completer.
        $user->setFirstname('Camille');

        $entityManager = $container->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
    }

    private function submitLogin(string $password, bool $rememberMe = false): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            'email' => self::EMAIL,
            'password' => $password,
        ]);
        if ($rememberMe) {
            $checkbox = $form['_remember_me'];
            \assert($checkbox instanceof ChoiceFormField);
            $checkbox->tick();
        }
        $this->client->submit($form);
    }

    public function testValidCredentialsOpenTheDashboard(): void
    {
        $this->submitLogin(self::PASSWORD);

        $this->assertResponseRedirects('/dashboard');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        // Case non cochée : la session seule, pas de cookie longue durée.
        $this->assertNull($this->client->getCookieJar()->get('REMEMBERME'));
    }

    public function testAWrongPasswordShowsTheErrorAndKeepsTheEmail(): void
    {
        $this->submitLogin('pas-le-bon');

        $this->assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.login-error', 'Adresse e-mail ou mot de passe incorrect.');
        $this->assertInputValueSame('email', self::EMAIL);

        // Toujours anonyme : l'espace membre renvoie vers la connexion.
        $this->client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/login');
    }

    public function testRememberMeSetsTheLongLivedCookie(): void
    {
        $this->submitLogin(self::PASSWORD, rememberMe: true);

        $this->assertResponseRedirects('/dashboard');
        $this->assertNotNull($this->client->getCookieJar()->get('REMEMBERME'));
    }

    public function testAForgedCsrfTokenIsRefused(): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Se connecter')->form([
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
        ]);
        $form['_csrf_token']->setValue('jeton-forge');
        $this->client->submit($form);

        $this->assertResponseRedirects('/login');
        $this->client->followRedirect();
        $this->assertSelectorExists('.login-error');
        $this->client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/login');
    }

    public function testFieldsHaveVisibleLabels(): void
    {
        $this->client->request('GET', '/login');

        $this->assertSelectorExists('label[for="login-email"]');
        $this->assertSelectorExists('input#login-email[name="email"]');
        $this->assertSelectorExists('label[for="login-password"]');
        $this->assertSelectorExists('input#login-password[name="password"]');
        $this->assertSelectorExists('button.password-toggle[aria-pressed="false"][aria-label="Afficher le mot de passe"]');
    }
}
