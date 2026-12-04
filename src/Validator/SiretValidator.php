<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Vérifie la forme seulement : l'existence de l'établissement n'est connue
 * que de l'API, interrogée à part.
 */
final class SiretValidator extends ConstraintValidator
{
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Siret) {
            throw new UnexpectedTypeException($constraint, Siret::class);
        }

        // Champ facultatif : rendre la saisie obligatoire serait le rôle
        // d'un NotBlank, pas de cette contrainte.
        if (null === $value || '' === $value) {
            return;
        }

        if (!is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        if (!SirenSiretFormat::isValidSiret($value)) {
            $this->context->buildViolation($constraint->message)->addViolation();
        }
    }
}
