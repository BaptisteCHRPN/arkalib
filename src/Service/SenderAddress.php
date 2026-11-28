<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Address;

/**
 * L'expéditeur (« From ») de tous les e-mails de l'application.
 *
 * Le réglage du back-office l'emporte, champ par champ ; laissé vide, c'est
 * la valeur technique de `.env` (MAILER_FROM_ADDRESS, MAILER_FROM_NAME) qui
 * s'applique. Un seul endroit décide, au lieu d'un par e-mail.
 */
final class SenderAddress
{
    public function __construct(
        private InstanceSettingsProvider $instance,
        #[Autowire(param: 'mailer_from_address')] private string $mailerFromAddress,
        #[Autowire(param: 'mailer_from_name')] private string $mailerFromName,
    ) {}

    public function address(): Address
    {
        $settings = $this->instance->settings();

        return new Address(
            $settings->getSenderEmail() ?? $this->mailerFromAddress,
            $settings->getSenderName() ?? $this->mailerFromName,
        );
    }
}
