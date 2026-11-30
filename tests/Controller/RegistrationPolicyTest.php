<?php

namespace App\Tests\Controller;

use App\Entity\Invitation;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Enum\RegistrationPolicy;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Qui peut se créer un compte, selon la politique d'inscription réglée dans
 * « Paramètres de l'instance ».
 */
final class RegistrationPolicyTest extends WebTestCase
{
    use InstanceSettingsTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function setPolicy(RegistrationPolicy $policy, ?string $contactEmail = null): void
    {
        $this->instanceSettings()
            ->setRegistrationPolicy($policy)
            ->setContactEmail($contactEmail);
        $this->saveInstanceSettings();
    }

    private function registeredAccount(string $email): ?User
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    // ─── Ouvertes (le comportement d'avant les réglages) ───

    public function testByDefaultAnyoneCanRegister(): void
    {
        $this->client->request('GET', '/register');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="registration_form"]');
    }

    public function testByDefaultTheLoginPageOffersToCreateAnAccount(): void
    {
        $this->client->request('GET', '/login');

        $this->assertSelectorExists('a[href="/register"]');
    }

    // ─── Fermées ───

    public function testWhenClosedTheRegisterPageExplainsWhyAndShowsNoForm(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('GET', '/register');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSelectorTextContains('h1', 'Les inscriptions sont fermées');
        $this->assertSelectorNotExists('form[name="registration_form"]');
    }

    /** Sans formulaire affiché, un envoi forgé ne doit pas passer non plus. */
    public function testWhenClosedAPostedFormCreatesNoAccount(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('POST', '/register', ['registration_form' => [
            'email' => 'intrus@example.com',
            'plainPassword' => ['first' => 'motdepasse', 'second' => 'motdepasse'],
        ]]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->registeredAccount('intrus@example.com'));
    }

    public function testWhenClosedThePageGivesTheContactAddressIfThereIsOne(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED, 'contact@lilas.example');

        $this->client->request('GET', '/register');

        $this->assertSelectorExists('a[href="mailto:contact@lilas.example"]');
    }

    public function testWhenClosedTheLoginPageNoLongerOffersToCreateAnAccount(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/register"]');
    }

    // ─── Sur invitation ───

    private const TOKEN = 'jeton-d-invitation-en-clair';
    private const INVITED = 'invitee@example.com';

    /**
     * Une invitation en attente pour INVITED, dont le lien porte TOKEN.
     * En base, seul le hash du jeton est gardé, comme le fait InvitationService.
     */
    private function createInvitation(string $expiresIn = '+7 days'): Invitation
    {
        $admin = new User();
        $admin->setEmail('admin-asso@example.com');
        $admin->setPassword('not-checked-by-loginUser');
        $admin->setFirstname('Test');
        $admin->setIsVerified(true);
        $organization = (new Organization())->setName('Les Lilas')->setSlug('les-lilas')->setIsActive(true);
        $organization->addUser($admin, OrganizationRole::ADMIN);

        $invitation = new Invitation(hash('sha256', self::TOKEN));
        $invitation->setEmail(self::INVITED);
        $invitation->setOrganisation($organization);
        $invitation->setInvitedBy($admin);
        $invitation->setExpiresAt(new \DateTimeImmutable($expiresIn));

        $this->entityManager->persist($admin);
        $this->entityManager->persist($organization);
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        return $invitation;
    }

    /** Le parcours réel : le lien de l'e-mail pose le jeton en session. */
    private function followTheInvitationLink(): void
    {
        $this->client->request('GET', '/invitation/' . self::TOKEN);
    }

    public function testOnInvitationOnlyAVisitorWithoutInvitationCannotRegister(): void
    {
        $this->setPolicy(RegistrationPolicy::INVITATION);

        $this->client->request('GET', '/register');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSelectorTextContains('h1', 'Les inscriptions se font sur invitation');
        $this->assertSelectorNotExists('form[name="registration_form"]');
    }

    public function testOnInvitationOnlyTheLoginPageOffersNoSignUpLink(): void
    {
        $this->setPolicy(RegistrationPolicy::INVITATION);

        $this->client->request('GET', '/login');

        $this->assertSelectorNotExists('a[href="/register"]');
    }

    public function testOnInvitationOnlyTheInvitedPersonGetsTheFormWithTheirAddress(): void
    {
        $this->setPolicy(RegistrationPolicy::INVITATION);
        $this->createInvitation();

        $this->followTheInvitationLink();
        $this->assertResponseRedirects('/register');
        $this->client->followRedirect();

        $this->assertResponseIsSuccessful();
        $this->assertInputValueSame('registration_form[email]', self::INVITED);
        $this->assertSelectorExists('input[name="registration_form[email]"][disabled]');
    }

    /**
     * La faille à fermer : InvitationService::accept() refuse une adresse
     * différente, mais le compte aurait été créé quand même. L'adresse envoyée
     * est donc ignorée, c'est celle de l'invitation qui compte.
     */
    public function testOnInvitationOnlyAnotherAddressCannotBeSubstituted(): void
    {
        $this->setPolicy(RegistrationPolicy::INVITATION);
        $this->createInvitation();
        $this->followTheInvitationLink();
        $crawler = $this->client->followRedirect();

        $values = $crawler->selectButton('S\'inscrire')->form()->getPhpValues();
        $values['registration_form']['email'] = 'autre@example.com';
        $values['registration_form']['plainPassword'] = ['first' => 'motdepasse', 'second' => 'motdepasse'];
        $this->client->request('POST', '/register', $values);

        $this->assertResponseRedirects('/register/pending');
        $this->assertNull($this->registeredAccount('autre@example.com'));
        $this->assertNotNull($this->registeredAccount(self::INVITED));
    }

    public function testOnInvitationOnlyAnExpiredInvitationDoesNotOpenRegistration(): void
    {
        $this->setPolicy(RegistrationPolicy::INVITATION);
        $this->createInvitation(expiresIn: '-1 day');
        // Le lien d'une invitation expirée ne pose pas le jeton : on le pose
        // à la main, comme s'il avait expiré entre le clic et l'inscription.
        $this->client->request('GET', '/login');
        $session = $this->client->getRequest()->getSession();
        $session->set('pending_invitation_token', self::TOKEN);
        $session->save();

        $this->client->request('GET', '/register');

        $this->assertResponseStatusCodeSame(403);
    }

    /** Ouvertes à tous : l'adresse reste libre, même avec une invitation. */
    public function testWhenOpenAnInvitedPersonCanStillChooseTheirAddress(): void
    {
        $this->createInvitation();
        $this->followTheInvitationLink();

        $this->client->followRedirect();

        $this->assertSelectorNotExists('input[name="registration_form[email]"][disabled]');
    }
}
