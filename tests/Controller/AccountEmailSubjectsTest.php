<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Les sujets des e-mails de compte : en français, sans faute, et identiques
 * d'un point d'envoi à l'autre pour un même message.
 */
final class AccountEmailSubjectsTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function createUser(string $email, bool $verified = true): void
    {
        $user = new User();
        $user->setEmail($email);
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setIsVerified($verified);
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($user);
        $entityManager->flush();
    }

    public function testRegistration(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('S\'inscrire')->form([
            'registration_form[email]' => 'nouvelle@example.com',
            'registration_form[plainPassword][first]' => 'motdepasse',
            'registration_form[plainPassword][second]' => 'motdepasse',
        ]));

        $this->assertEmailSubjectContains($this->getMailerMessage(), 'Confirmez votre adresse e-mail');
    }

    /** Le même message que l'inscription, donc le même sujet. */
    public function testResendingTheVerificationEmail(): void
    {
        $this->createUser('pasverifie@example.com', verified: false);

        $crawler = $this->client->request('GET', '/resend/verify/email');
        $this->client->submit($crawler->filter('form button[type="submit"]')->form([
            'resend_verification_email_form[email]' => 'pasverifie@example.com',
        ]));

        $this->assertEmailSubjectContains($this->getMailerMessage(), 'Confirmez votre adresse e-mail');
    }

    public function testForgottenPassword(): void
    {
        $this->createUser('oubli@example.com');

        $crawler = $this->client->request('GET', '/reset-password');
        $this->client->submit($crawler->selectButton('Envoyer le lien')->form([
            'reset_password_request_form[email]' => 'oubli@example.com',
        ]));

        $this->assertResponseRedirects('/reset-password/check-email');
        $this->assertEmailSubjectContains($this->getMailerMessage(), 'Réinitialisation de votre mot de passe');
    }

    /** On ne révèle pas si un compte existe : même réponse, aucun envoi. */
    public function testForgottenPasswordForAnUnknownAddressSendsNothing(): void
    {
        $crawler = $this->client->request('GET', '/reset-password');
        $this->client->submit($crawler->selectButton('Envoyer le lien')->form([
            'reset_password_request_form[email]' => 'inconnue@example.com',
        ]));

        $this->assertResponseRedirects('/reset-password/check-email');
        $this->assertEmailCount(0);
    }

    /** Une seconde demande trop rapprochée ne part pas, sans le dire. */
    public function testASecondRequestTooSoonIsSilentlyIgnored(): void
    {
        $this->createUser('oubli@example.com');

        for ($i = 0; $i < 2; ++$i) {
            $crawler = $this->client->request('GET', '/reset-password');
            $this->client->submit($crawler->selectButton('Envoyer le lien')->form([
                'reset_password_request_form[email]' => 'oubli@example.com',
            ]));
        }

        $this->assertResponseRedirects('/reset-password/check-email');
        $this->assertEmailCount(0, message: 'la seconde requête n\'envoie rien');
    }
}
