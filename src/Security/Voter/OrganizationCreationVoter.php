<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Enum\OrganizationCreationPolicy;
use App\Service\InstanceSettingsProvider;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Qui peut créer une organisation, selon le réglage de l'instance.
 *
 * Sans sujet : au moment de créer, l'organisation n'existe pas encore, et
 * personne n'en est donc administrateur. « Administrateurs de l'instance »
 * désigne ROLE_ADMIN (le back-office), jamais OrganizationRole::ADMIN.
 *
 * La route et les liens interrogent ce même attribut : la règle n'est
 * écrite qu'ici.
 */
final class OrganizationCreationVoter extends Voter
{
    public const CREATE = 'ORGANIZATION_CREATE';

    public function __construct(
        private InstanceSettingsProvider $instance,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CREATE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        if (!$token->getUser() instanceof User) {
            return false;
        }

        return match ($this->instance->settings()->getOrganizationCreationPolicy()) {
            OrganizationCreationPolicy::EVERYONE => true,
            OrganizationCreationPolicy::INSTANCE_ADMINS => in_array('ROLE_ADMIN', $token->getRoleNames(), true),
        };
    }
}
