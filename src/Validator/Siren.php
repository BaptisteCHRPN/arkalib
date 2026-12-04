<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Le SIREN, déjà normalisé (9 chiffres), respecte la clé de Luhn.
 *
 * Une valeur vide est acceptée : le SIREN est facultatif.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class Siren extends Constraint
{
    public string $message = 'Ce numéro SIREN n\'est pas valide : vérifiez qu\'il compte 9 chiffres, sans faute de frappe.';
}