<?php

namespace App\Validator;

/**
 * Règles de forme des identifiants du répertoire Sirene. Ne dit pas si la
 * structure existe : seule l'API peut le dire. Repère en revanche presque
 * toutes les fautes de frappe, sans appel réseau.
 *
 * Utilisée par les contraintes Siren et Siret, par la route de recherche
 * et par le service d'interrogation de l'API.
 */
final class SirenSiretFormat
{
    /**
     * La Poste n'a qu'un SIREN pour tous ses établissements : une partie de
     * ses SIRET ne respecte pas la clé de Luhn.
     */
    private const LA_POSTE_SIREN = '356000000';

    /**
     * Ne garde que les chiffres : espaces (y compris insécables), points,
     * tirets disparaissent. Ne tronque pas : 9 chiffres font un SIREN,
     * 14 un SIRET, c'est à l'appelant d'en décider.
     */
    public static function normalize(string $input): string
    {
        return preg_replace('/\D/', '', $input) ?? '';
    }

    /**
     * Attend une saisie déjà normalisée.
     */
    public static function isValidSiren(string $siren): bool
    {
        return 9 === strlen($siren)
            && ctype_digit($siren)
            && self::passesLuhn($siren);
    }

    /**
     * Attend une saisie déjà normalisée. Les 9 premiers chiffres doivent
     * eux-mêmes former un SIREN valide : un SIRET n'est que le SIREN suivi
     * du numéro de l'établissement.
     */
    public static function isValidSiret(string $siret): bool
    {
        if (14 !== strlen($siret) || !ctype_digit($siret)) {
            return false;
        }

        if (!self::isValidSiren(substr($siret, 0, 9))) {
            return false;
        }

        if (self::passesLuhn($siret)) {
            return true;
        }

        // Exception La Poste : la somme des chiffres est un multiple de 5.
        return str_starts_with($siret, self::LA_POSTE_SIREN)
            && 0 === array_sum(str_split($siret)) % 5;
    }

    /**
     * Clé de Luhn : en partant de la droite, on double un chiffre sur deux
     * (le deuxième, le quatrième…). Un double supérieur à 9 perd 9, ce qui
     * revient à additionner ses chiffres (14 → 1 + 4 = 5 = 14 - 9).
     * Le total doit être un multiple de 10.
     */
    private static function passesLuhn(string $digits): bool
    {
        $sum = 0;
        $length = strlen($digits);

        for ($i = 0; $i < $length; $i++) {
            $digit = (int) $digits[$length - 1 - $i];

            if (1 === $i % 2) {
                $digit *= 2;

                if ($digit > 9) {
                    $digit -= 9;
                }
            }

            $sum += $digit;
        }

        return 0 === $sum % 10;
    }
}