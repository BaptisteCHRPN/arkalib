<?php

namespace App\Tests\Service;

use App\Entity\InstanceSettings;
use App\Service\InstanceSettingsProvider;
use App\Service\SenderAddress;
use App\Service\TestEmailSender;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * L'e-mail de test. Le mailer est un « mock » : une fausse version dont on
 * vérifie aussi comment elle a été appelée (ici, avec quel e-mail).
 */
final class TestEmailSenderTest extends TestCase
{
    private InstanceSettings $settings;

    private function sender(MailerInterface $mailer): TestEmailSender
    {
        $this->settings = (new InstanceSettings())->setSenderEmail('compta@lilas.example')->setSenderName('Les Lilas');
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($this->settings);
        $instance = new InstanceSettingsProvider($entityManager, new NullLogger());

        return new TestEmailSender($mailer, new SenderAddress($instance, 'env@example.com', 'Env'), $instance, $entityManager);
    }

    public function testItSendsFromTheConfiguredSenderAndRecordsIt(): void
    {
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects($this->once())->method('send')->with($this->callback(
            static fn (Email $email) => 'admin@lilas.example' === $email->getTo()[0]->getAddress()
                && 'compta@lilas.example' === $email->getFrom()[0]->getAddress()
        ));

        $this->sender($mailer)->sendTo('admin@lilas.example');

        $this->assertNotNull($this->settings->getTestEmailSentAt());
    }

    /** Un envoi raté ne doit pas être compté comme réussi. */
    public function testAFailedSendIsNotRecorded(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new TransportException('Connexion au serveur SMTP refusée'));
        $sender = $this->sender($mailer);

        try {
            $sender->sendTo('admin@lilas.example');
            $this->fail('L\'échec aurait dû remonter.');
        } catch (TransportException) {
        }

        $this->assertNull($this->settings->getTestEmailSentAt());
    }
}
