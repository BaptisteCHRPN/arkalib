<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Double\FakeCompanyLookup;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * La route JSON de recherche par SIREN ou SIRET. La source est le faux
 * annuaire FakeCompanyLookup (bloc when@test de config/services.yaml) :
 * aucun appel réseau.
 */
final class CompanyLookupControllerTest extends WebTestCase
{
    private const URL = '/organisation/recherche-siren';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testAnonymousUserIsSentToTheLoginPage(): void
    {
        $this->client->request('GET', self::URL, ['q' => FakeCompanyLookup::ASSOCIATION_SIREN]);

        $this->assertResponseRedirects();
        $this->assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
        $this->assertSame([], $this->fakeLookup()->calls, 'la source ne doit pas être interrogée');
    }

    /**
     * Seul GET est permis : la route ne fait que lire.
     */
    public function testPostIsNotAllowed(): void
    {
        $this->logIn();

        $this->client->request('POST', self::URL, ['q' => FakeCompanyLookup::ASSOCIATION_SIREN]);

        $this->assertResponseStatusCodeSame(405);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidInputs(): iterable
    {
        yield 'rien de saisi' => ['', 'Saisissez un SIREN (9 chiffres) ou un SIRET (14 chiffres).'];
        yield 'trop court' => ['12345', 'Saisissez un SIREN (9 chiffres) ou un SIRET (14 chiffres).'];
        yield 'des lettres' => ['danone', 'Saisissez un SIREN (9 chiffres) ou un SIRET (14 chiffres).'];
        yield 'faute de frappe dans un SIREN' => ['552032535', 'Ce numéro n\'est pas valide : vérifiez qu\'il ne contient pas de faute de frappe.'];
        yield 'faute de frappe dans un SIRET' => ['47941722200028', 'Ce numéro n\'est pas valide : vérifiez qu\'il ne contient pas de faute de frappe.'];
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputIsRejectedWithoutQueryingTheSource(string $input, string $expectedMessage): void
    {
        $this->logIn();

        $data = $this->search($input);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['error' => $expectedMessage], $data);
        $this->assertSame([], $this->fakeLookup()->calls, 'une saisie invalide ne doit coûter aucun appel');
    }

    public function testSpacesAreRemovedBeforeTheSearch(): void
    {
        $this->logIn();

        $this->search('339 863 417');

        $this->assertResponseIsSuccessful();
        $this->assertSame([FakeCompanyLookup::ASSOCIATION_SIREN], $this->fakeLookup()->calls);
    }

    public function testAssociationFoundBySiren(): void
    {
        $this->logIn();

        $data = $this->search(FakeCompanyLookup::ASSOCIATION_SIREN);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/json');
        $this->assertSame([
            'name' => 'LES RESTAURANTS DU COEUR',
            'acronym' => null,
            'siren' => '339863417',
            'siret' => null,
            'rna' => 'W751074179',
            'legalCategoryCode' => '9230',
            'address' => '42 RUE DE CLICHY',
            'addressComplement' => null,
            'postalCode' => '75009',
            'city' => 'PARIS',
        ], $data['identity']);
        $this->assertSame('Adresse récupérée : siège social.', $data['origin']);
        $this->assertSame([], $data['warnings']);
    }

    public function testCompanyFoundBySirenIsFlaggedAsNotAnAssociation(): void
    {
        $this->logIn();

        $data = $this->search(FakeCompanyLookup::COMPANY_SIREN);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            ['D\'après le répertoire Sirene, cette structure n\'est pas une association (catégorie juridique 5599).'],
            $data['warnings'],
        );
    }

    public function testClosedSecondaryEstablishmentFoundBySiret(): void
    {
        $this->logIn();

        $data = $this->search('479 417 222 00029');

        $this->assertResponseIsSuccessful();
        $this->assertSame('47941722200029', $data['identity']['siret']);
        $this->assertSame('44 RUE SALOMON REINACH', $data['identity']['address']);
        $this->assertSame(
            'Adresse récupérée : établissement 479 417 222 00029. Attention, ce n\'est pas le siège social de la structure.',
            $data['origin'],
        );
        $this->assertSame([
            'Cet établissement est déclaré fermé dans le répertoire Sirene.',
            'D\'après le répertoire Sirene, cette structure n\'est pas une association (catégorie juridique 5499).',
        ], $data['warnings']);
    }

    public function testUnknownSirenGives404(): void
    {
        $this->logIn();

        $data = $this->search('000000000');

        $this->assertResponseStatusCodeSame(404);
        $this->assertStringStartsWith('Aucune structure ne correspond à ce SIREN', $data['error']);
    }

    public function testUnknownSiretGives404(): void
    {
        $this->logIn();

        // SIRET valide (le siège de Danone), absent du faux annuaire.
        $data = $this->search('55203253400703');

        $this->assertResponseStatusCodeSame(404);
        $this->assertStringStartsWith('Aucun établissement ne correspond à ce SIRET', $data['error']);
    }

    public function testUnavailableSourceGives503(): void
    {
        $this->logIn();

        $data = $this->search(FakeCompanyLookup::UNAVAILABLE_SIREN);

        $this->assertResponseStatusCodeSame(503);
        $this->assertSame(
            'Le service de recherche est momentanément indisponible. Réessayez dans quelques instants, ou remplissez les champs vous-même.',
            $data['error'],
        );
    }

    /**
     * Envoie la recherche et renvoie le JSON décodé.
     *
     * @return array<string, mixed>
     */
    private function search(string $input): array
    {
        $this->client->request('GET', self::URL, ['q' => $input]);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Un utilisateur connecté, sans organisation : la recherche ne dépend
     * d'aucune. Le prénom est obligatoire (ProfileCompletionSubscriber).
     */
    private function logIn(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $user = (new User())
            ->setEmail('recherche-siren@example.com')
            ->setPassword('not-checked-by-loginUser')
            ->setFirstname('Test');
        $entityManager->persist($user);
        $entityManager->flush();

        $this->client->loginUser($user);
    }

    /**
     * L'instance du faux annuaire utilisée par la dernière requête, pour
     * lire les numéros qu'elle a reçus.
     */
    private function fakeLookup(): FakeCompanyLookup
    {
        return static::getContainer()->get(FakeCompanyLookup::class);
    }
}
