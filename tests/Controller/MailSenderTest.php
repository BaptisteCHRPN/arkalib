<?php

namespace App\Tests\Controller;

use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Security\EmailVerifier;
use App\Security\PasswordResetMailer;
use App\Service\InvitationService;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * Chaque e-mail de l'application part avec l'expéditeur réglé dans
 * « Paramètres de l'instance ». Un test par envoi : c'est ainsi qu'on
 * s'assure qu'aucun n'a gardé l'ancienne valeur de `.env`.
 */
final class MailSenderTest extends WebTestCase
{
    use InstanceSettingsTrait;

    private const SENDER_EMAIL = 'compta@lilas.example';
    private const SENDER_NAME = 'Les Lilas';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $this->instanceSettings()
            ->setSenderName(self::SENDER_NAME)
            ->setSenderEmail(self::SENDER_EMAIL);
        $this->saveInstanceSettings();
    }

    private function createUser(string $email, bool $verified = true): User
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setIsVerified($verified);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function assertSentByTheConfiguredSender(): void
    {
        $this->assertEmailCount(1);
        /** @var Email $message */
        $message = $this->getMailerMessage();
        $this->assertCount(1, $message->getFrom());
        $this->assertSame(self::SENDER_EMAIL, $message->getFrom()[0]->getAddress());
        $this->assertSame(self::SENDER_NAME, $message->getFrom()[0]->getName());
    }

    public function testRegistration(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('S\'inscrire')->form([
            'registration_form[email]' => 'nouvelle@example.com',
            'registration_form[plainPassword][first]' => 'motdepasse',
            'registration_form[plainPassword][second]' => 'motdepasse',
        ]));

        $this->assertResponseRedirects('/register/pending');
        $this->assertSentByTheConfiguredSender();
    }

    /** La page d'attente dit de quelle adresse guetter l'e-mail. */
    public function testThePendingPageNamesTheConfiguredAddress(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('S\'inscrire')->form([
            'registration_form[email]' => 'nouvelle@example.com',
            'registration_form[plainPassword][first]' => 'motdepasse',
            'registration_form[plainPassword][second]' => 'motdepasse',
        ]));
        $this->client->followRedirect();

        $this->assertSelectorTextContains('body', self::SENDER_EMAIL);
    }

    public function testResendingTheVerificationEmail(): void
    {
        $this->createUser('pasverifie@example.com', verified: false);

        $crawler = $this->client->request('GET', '/resend/verify/email');
        $this->client->submit($crawler->filter('form button[type="submit"]')->form([
            'resend_verification_email_form[email]' => 'pasverifie@example.com',
        ]));

        $this->assertSentByTheConfiguredSender();
    }

    public function testForgottenPassword(): void
    {
        $this->createUser('oubli@example.com');

        $crawler = $this->client->request('GET', '/reset-password');
        $this->client->submit($crawler->selectButton('Envoyer le lien')->form([
            'reset_password_request_form[email]' => 'oubli@example.com',
        ]));

        $this->assertSentByTheConfiguredSender();
    }

    public function testChangingTheEmailAddress(): void
    {
        $user = $this->createUser('ancienne@example.com');
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/user/' . $user->getId() . '/edit');
        $this->client->submit($crawler->selectButton('Modifier mon email')->form([
            'change_email_form[newEmail]' => 'nouvelle@example.com',
        ]));

        $this->assertSentByTheConfiguredSender();
    }

    /** Depuis la fiche du back-office. */
    public function testVerificationEmailSentByTheBackOffice(): void
    {
        $user = $this->createUser('pasverifie@example.com', verified: false);

        static::getContainer()->get(EmailVerifier::class)->sendVerificationEmailTo($user);

        $this->assertSentByTheConfiguredSender();
    }

    /** Compte créé par le back-office ; même service que la réinitialisation. */
    public function testAccountInitializationLink(): void
    {
        $user = $this->createUser('creee@example.com');

        static::getContainer()->get(PasswordResetMailer::class)->sendAccountInitializationTo($user);

        $this->assertSentByTheConfiguredSender();
    }

    public function testInvitation(): void
    {
        $admin = $this->createUser('admin-asso@example.com');
        $organization = (new Organization())->setName('Les Lilas')->setSlug('les-lilas')->setIsActive(true);
        $organization->addUser($admin, OrganizationRole::ADMIN);
        $this->entityManager->persist($organization);
        $this->entityManager->flush();

        static::getContainer()->get(InvitationService::class)->invite('invitee@example.com', $organization, $admin);

        $this->assertSentByTheConfiguredSender();
    }
}
