<?php

namespace App\Service;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Envoie un e-mail de test avec l'expéditeur réglé, et note qu'il est parti.
 *
 * L'envoi est synchrone (messenger.yaml) : un échec remonte ici, et rien
 * n'est alors noté. C'est à l'appelant d'afficher l'erreur.
 */
final class TestEmailSender
{
    public function __construct(
        private MailerInterface $mailer,
        private SenderAddress $sender,
        private InstanceSettingsProvider $instance,
        private EntityManagerInterface $entityManager,
    ) {}

    public function sendTo(string $address): void
    {
        $this->mailer->send(
            (new TemplatedEmail())
                ->from($this->sender->address())
                ->to($address)
                ->subject('E-mail de test d\'Arkalib')
                ->htmlTemplate('emails/test_email.html.twig')
        );

        $settings = $this->instance->settings()->markTestEmailSent();
        // La ligne peut ne pas exister encore, si l'écran d'identité a été sauté.
        $this->entityManager->persist($settings);
        $this->entityManager->flush();
    }
}
