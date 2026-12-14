<?php

namespace App\Service;

/**
 * Lit un montant tapé à la main par un utilisateur français.
 *
 * Pour les champs qui ne passent pas par un MoneyType de formulaire, comme
 * le solde de départ de la carte « Trésorerie ».
 */
final class AmountParser
{
    /**
     * « 3 800,50 € » ou « -120.5 » → « 3800.50 », « -120.50 », prêt pour une
     * colonne decimal. Chaîne vide → null (non renseigné). Autre chose → false.
     */
    public static function parse(?string $input): string|false|null
    {
        // Espaces ordinaires et insécables, symbole euro : décoration.
        $cleaned = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', trim((string) $input));

        if ('' === $cleaned) {
            return null;
        }

        $cleaned = str_replace(',', '.', $cleaned);

        if (!preg_match('/^-?\d{1,10}(\.\d{1,2})?$/', $cleaned)) {
            return false;
        }

        return number_format((float) $cleaned, 2, '.', '');
    }
}
