<?php

namespace App\Enum;

/**
 * Qui peut créer une organisation sur l'instance.
 */
enum OrganizationCreationPolicy: string
{
    case EVERYONE = 'everyone';
    case ADMINS = 'admins';

    public function label(): string
    {
        return match ($this) {
            self::EVERYONE => 'Tous les membres',
            self::ADMINS => 'Les administrateurs uniquement',
        };
    }
}
