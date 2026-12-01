<?php

namespace App\Tests\Controller;

use App\Entity\Invitation;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Tests\InstanceSettingsTrait;
use App\Tests\LegalNoticeTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Ce que change le réglage « Exiger la vérification de l'adresse e-mail ».
 * Exigée (par défaut) : rien ne change, voir MailSenderTest et UserCheckerTest.
 */
final class EmailVerificationPolicyTest extends WebTestCase
{
    use InstanceSettingsTrait;
    use LegalNoticeTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function verificationNotRequired(): void
    {
        $this->instanceSettings()->setEmailVerificationRequired(false);
        $this->saveInstanceSettings();
    }

    private function register(string $email): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('S\'inscrire')->form([
            'registration_form[email]' => $email,
            'registration_form[plainPassword][first]' => 'motdepasse',
            'registration_form[plainPassword][second]' => 'motdepasse',
        ]));
    }

    private function account(string $email): ?User
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    private function createUser(string $email, array $roles = [], bool $verified = true): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setRoles($roles);
        $user->setIsVerified($verified);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    public function testRegistrationSendsNoVerificationEmailAndLogsIn(): void
    {
        $this->verificationNotRequired();

        $this->register('nouvelle@example.com');

        $this->assertEmailCount(0);
        $this->assertResponseRedirects('/dashboard');

        // Connectée : l'espace membre ne renvoie pas vers /login, mais vers
        // la complétion du profil (le prénom manque encore).
        $this->client->request('GET', '/dashboard');
        $this->assertResponseRedirects('/profil/completer');
    }

    /** Ce qui est vrai reste écrit : l'adresse n'a pas été vérifiée. */
    public function testTheAccountStaysMarkedAsUnverified(): void
    {
        $this->verificationNotRequired();

        $this->register('nouvelle@example.com');

        $this->assertFalse($this->account('nouvelle@example.com')->isVerified());
    }

    /**
     * Sans e-mail de vérification, l'invitation ne peut plus être acceptée au
     * clic sur ce lien : c'est la connexion immédiate qui s'en charge
     * (InvitationSubscriber).
     */
    public function testAPendingInvitationIsAcceptedRightAway(): void
    {
        $this->verificationNotRequired();
        $admin = $this->createUser('admin-asso@example.com');
        $organization = (new Organization())->setName('Les Lilas')->setSlug('les-lilas')->setIsActive(true);
        $organization->addUser($admin, OrganizationRole::ADMIN);
        $invitation = new Invitation(hash('sha256', 'jeton-en-clair'));
        $invitation->setEmail('invitee@example.com');
        $invitation->setOrganisation($organization);
        $invitation->setInvitedBy($admin);
        $this->entityManager->persist($organization);
        $this->entityManager->persist($invitation);
        $this->entityManager->flush();

        $this->client->request('GET', '/invitation/jeton-en-clair');
        $this->register('invitee@example.com');

        $account = $this->account('invitee@example.com');
        $this->assertCount(1, $account->getOrganizations());
        $this->assertSame('Les Lilas', $account->getOrganizations()->first()->getName());
    }

    // ─── Back-office ───

    public function testTheBackOfficeRaisesUnverifiedAccountsWhenVerificationIsRequired(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));
        $this->createUser('jamais@example.com', verified: false);

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorTextContains('.attention-warning', 'non vérifié');
    }

    /** Non exigée, la vérification n'empêche personne d'entrer : rien à signaler. */
    public function testTheBackOfficeDoesNotRaiseUnverifiedAccountsOtherwise(): void
    {
        // Sans e-mail de test ni mentions légales, le tableau de bord le
        // signalerait aussi.
        $this->instanceSettings()->markTestEmailSent();
        $this->publishLegalNotice();
        $this->verificationNotRequired();
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));
        $this->createUser('jamais@example.com', verified: false);

        $this->client->request('GET', '/admin/backoffice');

        $this->assertSelectorNotExists('.attention-warning');
        $this->assertSelectorTextContains('.attention-good', 'Rien à signaler');
    }

    /** Réactiver l'exigence bloquerait ces comptes : la page le dit. */
    public function testTheSettingsPageWarnsAboutReenablingVerification(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));

        $this->client->request('GET', '/admin/parametres');

        $this->assertSelectorTextContains('form', 'les comptes non vérifiés ne pourront plus se connecter');
    }
}
