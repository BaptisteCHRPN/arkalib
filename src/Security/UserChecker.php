<?php

namespace App\Security;

use App\Entity\User as AppUser;
use App\Service\InstanceSettingsProvider;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class UserChecker implements UserCheckerInterface
{
    public function __construct(
        private InstanceSettingsProvider $instance,
    ) {}

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof AppUser) {
            return;
        }

        // Vérification non exigée par l'instance : un compte non vérifié le
        // reste, mais peut se connecter.
        if (!$this->instance->settings()->isEmailVerificationRequired()) {
            return;
        }

        if (!$user->isVerified()) {
            throw new CustomUserMessageAuthenticationException(
                'Votre compte n\'est pas encore vérifié. Veuillez consulter vos emails. <a href="/resend/verify/email">Renvoyer l\'email</a>'
            );
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {

    }
}
