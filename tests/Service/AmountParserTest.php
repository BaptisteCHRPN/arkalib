<?php

namespace App\Tests\Service;

use App\Service\AmountParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Un montant tel qu'un trésorier le tape à la main.
 */
final class AmountParserTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string|false|null}>
     */
    public static function inputs(): iterable
    {
        yield 'virgule décimale' => ['3800,50', '3800.50'];
        yield 'point décimal' => ['3800.5', '3800.50'];
        yield 'espaces et euro' => ['3 800,50 €', '3800.50'];
        yield 'espace insécable' => ["3\u{00A0}800", '3800.00'];
        yield 'découvert' => ['-120,5', '-120.50'];
        yield 'zéro' => ['0', '0.00'];
        yield 'vide : non renseigné' => ['', null];
        yield 'espaces seuls : non renseigné' => ['   ', null];
        yield 'null : non renseigné' => [null, null];
        yield 'texte' => ['beaucoup', false];
        yield 'trois décimales' => ['12,345', false];
        yield 'deux séparateurs' => ['1.234,56', false];
    }

    #[DataProvider('inputs')]
    public function testParseAmount(?string $input, string|false|null $expected): void
    {
        $this->assertSame($expected, AmountParser::parse($input));
    }
}
