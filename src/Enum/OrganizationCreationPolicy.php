<?php

namespace App\Enum;

/**
 * Qui peut créer une organisation sur l'instance.
 *
 * INSTANCE_ADMINS désigne les administrateurs de l'instance (ROLE_ADMIN, le
 * back-office), jamais les administrateurs d'une association
 * (OrganizationRole::ADMIN) : au moment de la création, l'organisation n'existe
 * pas encore, personne n'en est donc administrateur.
 */
enum OrganizationCreationPolicy: string
{
    case EVERYONE = 'everyone';
    case INSTANCE_ADMINS = 'instance_admins';

    public function label(): string
    {
        return match ($this) {
            self::EVERYONE => 'Tous les membres',
            self::INSTANCE_ADMINS => 'Les administrateurs de l\'instance uniquement',
        };
    }
}
