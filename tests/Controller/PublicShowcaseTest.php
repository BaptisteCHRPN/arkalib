<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Enum\RegistrationPolicy;
use App\Tests\InstanceSettingsTrait;
use App\Tests\LegalNoticeTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les pages de présentation (accueil commercial, À propos, Contact, CGV) sont
 * conservées dans le code mais coupées par PUBLIC_SHOWCASE_ENABLED, à 0 par
 * défaut. Ces tests figent les deux positions de l'interrupteur.
 */
final class PublicShowcaseTest extends WebTestCase
{
    use InstanceSettingsTrait;
    use LegalNoticeTrait;

    private const ENV = 'PUBLIC_SHOWCASE_ENABLED';

    private ?string $previousEnv = null;
    private ?string $previousServer = null;

    protected function setUp(): void
    {
        $this->previousEnv = $_ENV[self::ENV] ?? null;
        $this->previousServer = $_SERVER[self::ENV] ?? null;
    }

    protected function tearDown(): void
    {
        $this->restore($_ENV, $this->previousEnv);
        $this->restore($_SERVER, $this->previousServer);

        parent::tearDown();
    }

    private function restore(array &$superglobal, ?string $value): void
    {
        if ($value === null) {
            unset($superglobal[self::ENV]);
        } else {
            $superglobal[self::ENV] = $value;
        }
    }

    /**
     * La variable est lue au démarrage du noyau : il faut la poser avant
     * createClient().
     */
    private function clientWithShowcase(bool $enabled): KernelBrowser
    {
        $_ENV[self::ENV] = $_SERVER[self::ENV] = $enabled ? '1' : '0';

        return static::createClient();
    }

    private function createUser(): User
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail('marie@example.com');
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Marie');
        $user->setIsVerified(true);
        $entityManager->persist($user);
        $entityManager->flush();

        return $user;
    }

    public static function showcasePages(): iterable
    {
        yield 'À propos' => ['/a-porpos'];
        yield 'Contact' => ['/contact'];
        yield 'CGV' => ['/cgv'];
        yield 'CGU' => ['/cgu'];
    }

    // ── Interrupteur à 0 (par défaut) ──

    public function testHomeSendsAVisitorToTheLoginPage(): void
    {
        $client = $this->clientWithShowcase(false);

        $client->request('GET', '/');

        $this->assertResponseRedirects('/login');
    }

    public function testHomeSendsAMemberToTheirDashboard(): void
    {
        $client = $this->clientWithShowcase(false);
        $client->loginUser($this->createUser());

        $client->request('GET', '/');

        $this->assertResponseRedirects('/dashboard');
    }

    #[DataProvider('showcasePages')]
    public function testShowcasePagesAreNotFound(string $url): void
    {
        $client = $this->clientWithShowcase(false);

        $client->request('GET', $url);

        $this->assertResponseStatusCodeSame(404);
    }

    public function testPublicLayoutDoesNotLinkToDisabledPages(): void
    {
        $client = $this->clientWithShowcase(false);

        $client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/contact"]');
        $this->assertSelectorNotExists('a[href="/a-porpos"]');
        $this->assertSelectorNotExists('a[href="/cgv"]');
        $this->assertSelectorNotExists('a[href="/cgu"]');
        // L'en-tête minimal se contente du nom de l'instance.
        $this->assertSelectorNotExists('header a[href="/register"]');
        $this->assertSelectorExists('header a[href="/"]');
    }

    public function testAConnectedMemberCanStillLogOutFromAPublicPage(): void
    {
        // complete_profile.html.twig, imposée à tout membre sans prénom, est
        // bâtie sur base.html.twig : sans ce lien, il n'aurait aucune issue.
        $client = $this->clientWithShowcase(false);
        $client->loginUser($this->createUser());
        $this->publishLegalNotice();

        $client->request('GET', '/mentions-legales');

        $this->assertSelectorExists('header a[href="/logout"]');
    }

    public function testRegistrationAsksForNoTerms(): void
    {
        $client = $this->clientWithShowcase(false);

        $client->request('GET', '/register');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('input[name="registration_form[agreeTerms]"]');
        $this->assertSelectorNotExists('#cguModal');
        $this->assertSelectorExists('a[href="/login"]');
    }

    public function testRegistrationSucceedsWithoutTerms(): void
    {
        $client = $this->clientWithShowcase(false);
        $client->request('GET', '/register');

        $client->submitForm("S'inscrire", [
            'registration_form[email]' => 'nouveau@example.com',
            'registration_form[plainPassword][first]' => 'MotDePasse123',
            'registration_form[plainPassword][second]' => 'MotDePasse123',
        ]);

        $this->assertResponseRedirects('/register/pending');
        $this->assertNotNull(
            static::getContainer()->get(EntityManagerInterface::class)
                ->getRepository(User::class)
                ->findOneBy(['email' => 'nouveau@example.com'])
        );
    }

    // ── Interrupteur à 1 ──

    public function testHomeShowsTheShowcaseWhenEnabled(): void
    {
        $client = $this->clientWithShowcase(true);

        $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#hero-heading');
        $this->assertSelectorExists('a[href="/contact"]');
    }

    public function testRegistrationRequiresTermsWhenEnabled(): void
    {
        $client = $this->clientWithShowcase(true);

        $client->request('GET', '/register');

        $this->assertSelectorExists('input[name="registration_form[agreeTerms]"]');
        $this->assertSelectorExists('#cguModal');
    }

    #[DataProvider('showcasePages')]
    public function testShowcasePagesAreReachableWhenEnabled(string $url): void
    {
        $client = $this->clientWithShowcase(true);

        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
    }

    public static function pagesWithASignUpButton(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'À propos' => ['/a-porpos'];
    }

    /** La vitrine ne promet pas une inscription que l'instance refuse. */
    #[DataProvider('pagesWithASignUpButton')]
    public function testTheShowcaseOffersNoSignUpWhenRegistrationIsNotOpen(string $url): void
    {
        $client = $this->clientWithShowcase(true);
        $this->instanceSettings()->setRegistrationPolicy(RegistrationPolicy::INVITATION);
        $this->saveInstanceSettings();

        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/register"]');
    }
}
