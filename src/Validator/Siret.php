<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Le SIRET, déjà normalisé (14 chiffres), respecte la clé de Luhn (ou la
 * règle propre à La Poste) et commence par un SIREN valide.
 *
 * Une valeur vide est acceptée : le SIRET est facultatif, et son absence
 * signifie que l'adresse enregistrée est celle du siège.
 *
 * La cohérence avec le SIREN de l'organisation n'est pas vérifiée ici :
 * elle porte sur deux propriétés, voir l'entité Organization.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class Siret extends Constraint
{
    public string $message = 'Ce numéro SIRET n\'est pas valide : vérifiez qu\'il compte 14 chiffres, sans faute de frappe.';
}
