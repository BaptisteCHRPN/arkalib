<?php

namespace App\Tests\Service;

use App\Model\CompanyIdentity;
use App\Service\CompanyLookup\CompanyLookupUnavailableException;
use App\Service\CompanyLookup\RechercheEntreprisesLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Le service qui interroge l'API Recherche d'entreprises, face à des
 * réponses fabriquées : MockHttpClient remplace le réseau, aucune requête
 * ne sort de la machine.
 *
 * Les réponses reprennent la forme des vraies (vérifiées par curl le
 * 2026-12-03), réduites aux champs que le service lit.
 */
final class RechercheEntreprisesLookupTest extends TestCase
{
    private const BASE_URI = 'https://recherche-entreprises.api.gouv.fr';

    private MockHttpClient $httpClient;

    // ------------------------------------------------------------------
    // Recherche par SIREN
    // ------------------------------------------------------------------

    public function testSirenFoundGivesTheHeadOfficeIdentity(): void
    {
        $identity = $this->lookup(new JsonMockResponse(self::found(self::danone())))
            ->findBySiren('552032534');

        $this->assertInstanceOf(CompanyIdentity::class, $identity);
        $this->assertSame('552032534', $identity->siren);
        $this->assertSame('DANONE', $identity->name);
        $this->assertNull($identity->acronym);
        $this->assertNull($identity->siret, 'recherche par SIREN : adresse du siège, pas de SIRET');
        $this->assertNull($identity->rna);
        $this->assertSame('5599', $identity->legalCategoryCode);
        $this->assertSame('59-61 RUE LA FAYETTE', $identity->address);
        $this->assertNull($identity->addressComplement);
        $this->assertSame('75009', $identity->postalCode);
        $this->assertSame('PARIS', $identity->city);
        $this->assertTrue($identity->isHeadOffice);
        $this->assertTrue($identity->active);
        $this->assertTrue($identity->establishmentActive);
    }

    public function testSirenRequestSendsTheExpectedParameters(): void
    {
        $response = new JsonMockResponse(self::found(self::danone()));

        $this->lookup($response)->findBySiren('552032534');

        $this->assertSame(1, $this->httpClient->getRequestsCount());
        $this->assertSame('GET', $response->getRequestMethod());
        $this->assertStringStartsWith(self::BASE_URI.'/search?', $response->getRequestUrl());
        $this->assertSame(
            ['q' => '552032534', 'minimal' => 'true', 'include' => 'siege,complements'],
            $this->sentQuery($response),
        );
    }

    public function testAssociationGivesItsRnaAndComplement(): void
    {
        $identity = $this->lookup(new JsonMockResponse(self::found(self::croixRouge())))
            ->findBySiren('775672272');

        $this->assertSame('CRF', $identity?->acronym);
        $this->assertSame('W751004076', $identity?->rna);
        $this->assertSame('9230', $identity?->legalCategoryCode);
        $this->assertSame('98 RUE DIDOT', $identity?->address);
        $this->assertSame('SITE CROIX ROUGE', $identity?->addressComplement);
    }

    public function testRepetitionIndexIsPlacedAfterTheNumber(): void
    {
        $result = self::croixRouge();
        $result['siege']['indice_repetition'] = 'B';

        $identity = $this->lookup(new JsonMockResponse(self::found($result)))->findBySiren('775672272');

        $this->assertSame('98 B RUE DIDOT', $identity?->address);
    }

    /** L'API répond 200 même quand elle ne trouve rien. */
    public function testUnknownNumberGivesNull(): void
    {
        $lookup = $this->lookup(new JsonMockResponse(['results' => [], 'total_results' => 0]));

        $this->assertNull($lookup->findBySiren('552032534'));
    }

    /**
     * Défense en profondeur : q est une recherche plein texte, le premier
     * résultat peut être une autre structure.
     */
    public function testAnotherStructureInTheResultGivesNull(): void
    {
        $lookup = $this->lookup(new JsonMockResponse(self::found(self::croixRouge())));

        $this->assertNull($lookup->findBySiren('552032534'));
    }

    public function testNotDisclosedValuesBecomeNull(): void
    {
        $result = self::croixRouge();
        $result['sigle'] = '[ND]';
        $result['siege'] = array_merge($result['siege'], [
            'complement_adresse' => '[ND]',
            'numero_voie' => '[ND]',
            'type_voie' => '[ND]',
            'libelle_voie' => '[ND]',
        ]);

        $identity = $this->lookup(new JsonMockResponse(self::found($result)))->findBySiren('775672272');

        $this->assertNull($identity?->acronym);
        $this->assertNull($identity?->address);
        $this->assertNull($identity?->addressComplement);
        // Ce qui reste diffusé est conservé.
        $this->assertSame('PARIS', $identity?->city);
    }

    public function testCeasedStructureIsReportedAsInactive(): void
    {
        $result = self::danone();
        $result['etat_administratif'] = 'C';

        $identity = $this->lookup(new JsonMockResponse(self::found($result)))->findBySiren('552032534');

        $this->assertFalse($identity?->active);
    }

    // ------------------------------------------------------------------
    // Recherche par SIRET
    // ------------------------------------------------------------------

    public function testSiretRequestAlsoAsksForMatchingEstablishments(): void
    {
        $response = new JsonMockResponse(self::found(self::danoneWithHeadOfficeEstablishment()));

        $this->lookup($response)->findBySiret('55203253400703');

        $this->assertSame(
            ['q' => '55203253400703', 'minimal' => 'true', 'include' => 'siege,complements,matching_etablissements'],
            $this->sentQuery($response),
        );
    }

    public function testHeadOfficeSiretKeepsTheDetailedAddress(): void
    {
        $identity = $this->lookup(new JsonMockResponse(self::found(self::danoneWithHeadOfficeEstablishment())))
            ->findBySiret('55203253400703');

        $this->assertSame('55203253400703', $identity?->siret);
        $this->assertSame('59-61 RUE LA FAYETTE', $identity?->address);
        $this->assertTrue($identity?->isHeadOffice);
    }

    public function testClosedSecondaryEstablishmentGivesItsOwnAddress(): void
    {
        $identity = $this->lookup(new JsonMockResponse(self::found(self::biagouDanon())))
            ->findBySiret('47941722200029');

        $this->assertSame('479417222', $identity?->siren);
        $this->assertSame('47941722200029', $identity?->siret);
        // L'adresse de l'établissement, pas celle du siège (Lyon 5e).
        $this->assertSame('44 RUE SALOMON REINACH', $identity?->address);
        $this->assertNull($identity?->addressComplement, 'l\'API ne détaille pas l\'adresse d\'un établissement');
        $this->assertSame('69007', $identity?->postalCode);
        $this->assertSame('LYON', $identity?->city);
        $this->assertFalse($identity?->isHeadOffice);
        $this->assertTrue($identity?->active, 'la structure est active…');
        $this->assertFalse($identity?->establishmentActive, '…mais cet établissement est fermé');
    }

    public function testCedexAfterTheCityIsAlsoRemovedFromTheStreet(): void
    {
        $result = self::biagouDanon();
        $result['matching_etablissements'][0]['adresse'] = '44 RUE SALOMON REINACH 69007 LYON CEDEX 07';

        $identity = $this->lookup(new JsonMockResponse(self::found($result)))->findBySiret('47941722200029');

        $this->assertSame('44 RUE SALOMON REINACH', $identity?->address);
    }

    /** La structure est trouvée, mais pas l'établissement demandé. */
    public function testSiretMissingFromMatchingEstablishmentsGivesNull(): void
    {
        $result = self::biagouDanon();
        $result['matching_etablissements'] = [];

        $lookup = $this->lookup(new JsonMockResponse(self::found($result)));

        $this->assertNull($lookup->findBySiret('47941722200029'));
    }

    // ------------------------------------------------------------------
    // Pannes : la source n'a pas pu répondre
    // ------------------------------------------------------------------

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'trop d\'appels (429)' => [new MockResponse('{"erreur": "Too Many Requests"}', ['http_code' => 429])];
        yield 'erreur du serveur (500)' => [new MockResponse('', ['http_code' => 500])];
        yield 'maintenance (503)' => [new MockResponse('', ['http_code' => 503])];
        // « error » simule une panne avant toute réponse : DNS, connexion…
        yield 'réseau coupé' => [new MockResponse('', ['error' => 'Could not resolve host'])];
        yield 'réponse qui n\'est pas du JSON' => [new MockResponse('<html>Maintenance</html>', ['http_code' => 200])];
    }

    #[DataProvider('failures')]
    public function testFailureBecomesUnavailableException(MockResponse $response): void
    {
        try {
            $this->lookup($response)->findBySiren('552032534');
            $this->fail('Une CompanyLookupUnavailableException était attendue.');
        } catch (CompanyLookupUnavailableException $e) {
            // L'erreur technique d'origine est conservée pour les journaux.
            $this->assertInstanceOf(ExceptionInterface::class, $e->getPrevious());
        }
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * Le service branché sur un faux client HTTP qui rendra ces réponses,
     * dans l'ordre. Une requête de trop ferait échouer le test.
     */
    private function lookup(MockResponse ...$responses): RechercheEntreprisesLookup
    {
        $this->httpClient = new MockHttpClient($responses, self::BASE_URI);

        return new RechercheEntreprisesLookup($this->httpClient);
    }

    /**
     * Les paramètres réellement envoyés dans l'URL, sous forme de tableau.
     *
     * @return array<string, string>
     */
    private function sentQuery(MockResponse $response): array
    {
        parse_str((string) parse_url($response->getRequestUrl(), PHP_URL_QUERY), $query);

        return $query;
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private static function found(array $result): array
    {
        return ['results' => [$result], 'total_results' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1];
    }

    /**
     * Une société : siège avec une plage de numéros, pas de RNA.
     *
     * @return array<string, mixed>
     */
    private static function danone(): array
    {
        return [
            'siren' => '552032534',
            'nom_raison_sociale' => 'DANONE',
            'sigle' => null,
            'nature_juridique' => '5599',
            'etat_administratif' => 'A',
            'siege' => [
                'siret' => '55203253400703',
                'adresse' => '59-61 RUE LA FAYETTE 75009 PARIS',
                'complement_adresse' => null,
                'numero_voie' => '59',
                'dernier_numero_voie' => '61',
                'indice_repetition' => null,
                'type_voie' => 'RUE',
                'libelle_voie' => 'LA FAYETTE',
                'code_postal' => '75009',
                'libelle_commune' => 'PARIS',
                'est_siege' => true,
                'etat_administratif' => 'A',
            ],
            'complements' => ['identifiant_association' => null],
        ];
    }

    /**
     * Danone cherchée par le SIRET de son siège.
     *
     * @return array<string, mixed>
     */
    private static function danoneWithHeadOfficeEstablishment(): array
    {
        $result = self::danone();
        $result['matching_etablissements'] = [[
            'siret' => '55203253400703',
            'adresse' => '59-61 RUE LA FAYETTE 75009 PARIS',
            'code_postal' => '75009',
            'libelle_commune' => 'PARIS',
            'est_siege' => true,
            'etat_administratif' => 'A',
        ]];

        return $result;
    }

    /**
     * Une association : sigle, RNA, complément d'adresse.
     *
     * @return array<string, mixed>
     */
    private static function croixRouge(): array
    {
        return [
            'siren' => '775672272',
            'nom_raison_sociale' => 'CROIX ROUGE FRANCAISE',
            'sigle' => 'CRF',
            'nature_juridique' => '9230',
            'etat_administratif' => 'A',
            'siege' => [
                'siret' => '77567227221138',
                'adresse' => 'SITE CROIX ROUGE 98 RUE DIDOT 75014 PARIS',
                'complement_adresse' => 'SITE CROIX ROUGE',
                'numero_voie' => '98',
                'dernier_numero_voie' => null,
                'indice_repetition' => null,
                'type_voie' => 'RUE',
                'libelle_voie' => 'DIDOT',
                'code_postal' => '75014',
                'libelle_commune' => 'PARIS',
                'est_siege' => true,
                'etat_administratif' => 'A',
            ],
            'complements' => ['identifiant_association' => 'W751004076'],
        ];
    }

    /**
     * Une société cherchée par le SIRET d'un établissement secondaire fermé.
     *
     * @return array<string, mixed>
     */
    private static function biagouDanon(): array
    {
        return [
            'siren' => '479417222',
            'nom_raison_sociale' => 'SARL BIAGOU DANON',
            'sigle' => 'SARL B D',
            'nature_juridique' => '5499',
            'etat_administratif' => 'A',
            'siege' => [
                'siret' => '47941722200037',
                'adresse' => '3 RUE DU VIEL RENVERSE 69005 LYON',
                'complement_adresse' => null,
                'numero_voie' => '3',
                'dernier_numero_voie' => null,
                'indice_repetition' => null,
                'type_voie' => 'RUE',
                'libelle_voie' => 'DU VIEL RENVERSE',
                'code_postal' => '69005',
                'libelle_commune' => 'LYON',
                'est_siege' => true,
                'etat_administratif' => 'A',
            ],
            'complements' => ['identifiant_association' => null],
            'matching_etablissements' => [[
                'siret' => '47941722200029',
                'adresse' => '44 RUE SALOMON REINACH 69007 LYON',
                'code_postal' => '69007',
                'libelle_commune' => 'LYON',
                'est_siege' => false,
                'etat_administratif' => 'F',
            ]],
        ];
    }
}
