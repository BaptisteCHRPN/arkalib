<?php

namespace App\Enum;

/**
 * Qui peut se créer un compte sur l'instance.
 */
enum RegistrationPolicy: string
{
    case OPEN = 'open';
    case INVITATION = 'invitation';
    case CLOSED = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::OPEN => 'Ouvertes à tous',
            self::INVITATION => 'Sur invitation uniquement',
            self::CLOSED => 'Fermées',
        };
    }
}
