<?php

namespace App\Tests\Validator;

use App\Validator\SirenSiretFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles de forme des identifiants Sirene (SIREN, SIRET). Logique pure :
 * ni noyau Symfony, ni base, ni réseau.
 *
 * Les numéros utilisés existent réellement (vérifiés sur l'API Recherche
 * d'entreprises), sauf ceux présentés comme des fautes de frappe.
 */
final class SirenSiretFormatTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function inputsToNormalize(): iterable
    {
        yield 'déjà propre' => ['775672272', '775672272'];
        yield 'espaces' => ['775 672 272', '775672272'];
        yield 'points' => ['775.672.272', '775672272'];
        yield 'espaces autour' => ['  775672272  ', '775672272'];
        yield 'espaces insécables copiés depuis un site' => ["775\u{00A0}672\u{00A0}272", '775672272'];
        // Un SIRET n'est plus tronqué : il désigne un établissement précis.
        yield 'SIRET conservé entier' => ['552 032 534 00703', '55203253400703'];
        yield 'saisie vide' => ['', ''];
        yield 'aucun chiffre' => ['abc', ''];
    }

    #[DataProvider('inputsToNormalize')]
    public function testNormalizeKeepsOnlyDigits(string $input, string $expected): void
    {
        $this->assertSame($expected, SirenSiretFormat::normalize($input));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sirens(): iterable
    {
        yield 'SIREN valide' => ['552032534', true];
        yield 'autre SIREN valide' => ['775672272', true];
        yield 'SIREN de La Poste' => ['356000000', true];
        yield 'faute de frappe sur le dernier chiffre' => ['552032535', false];
        yield 'deux chiffres inversés' => ['552032543', false];
        yield 'un chiffre en moins' => ['55203253', false];
        yield 'un SIRET n\'est pas un SIREN' => ['55203253400703', false];
        // La normalisation est l'affaire de l'appelant : on ne valide que
        // des chiffres, pour ne jamais confondre les deux étapes.
        yield 'saisie non normalisée' => ['552 032 534', false];
        yield 'lettres' => ['abcdefghi', false];
        yield 'vide' => ['', false];
    }

    #[DataProvider('sirens')]
    public function testIsValidSiren(string $siren, bool $expected): void
    {
        $this->assertSame($expected, SirenSiretFormat::isValidSiren($siren));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sirets(): iterable
    {
        yield 'SIRET d\'un siège' => ['55203253400703', true];
        yield 'SIRET d\'un établissement secondaire' => ['47941722200029', true];
        yield 'faute de frappe sur le dernier chiffre' => ['47941722200028', false];
        yield 'un chiffre en moins' => ['5520325340070', false];
        yield 'un SIREN n\'est pas un SIRET' => ['552032534', false];
        yield 'saisie non normalisée' => ['552 032 534 00703', false];
        yield 'vide' => ['', false];
        // La Poste : un seul SIREN pour tous ses établissements, dont les
        // SIRET suivent la clé de Luhn ou une somme multiple de 5.
        yield 'La Poste, siège (clé de Luhn)' => ['35600000000048', true];
        yield 'La Poste, établissement (somme multiple de 5)' => ['35600000049837', true];
        yield 'La Poste, aucune des deux règles' => ['35600000049838', false];
        // L'exception ne vaut que pour La Poste : ce numéro a une somme
        // multiple de 5 mais une clé de Luhn fausse.
        yield 'somme multiple de 5 hors La Poste' => ['55203253400704', false];
    }

    #[DataProvider('sirets')]
    public function testIsValidSiret(string $siret, bool $expected): void
    {
        $this->assertSame($expected, SirenSiretFormat::isValidSiret($siret));
    }
}