<?php

namespace App\Tests\Controller;

use App\Entity\Budget;
use App\Entity\Organization;
use App\Entity\Reallocation;
use App\Entity\ReallocationLine;
use App\Entity\RevenueProtectionOverride;
use App\Entity\User;
use App\Enum\OrganizationRole;
use App\Enum\ReallocationInstance;
use App\Model\RevenueProtectionResult;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class MemberOrganizationControllerTest extends WebTestCase
{
    use RevenueProtectionScenarioTrait;

    public function testNonMemberCannotDeleteOrganization(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Autre organisation');
        $organization->setSlug('autre-organisation-test');
        $organization->setIsActive(true);
        $entityManager->persist($organization);

        $outsider = new User();
        $outsider->setEmail('outsider@example.com');
        $outsider->setPassword('not-checked-by-loginUser');
        $outsider->setFirstname('Test');
        $entityManager->persist($outsider);

        $entityManager->flush();

        $client->loginUser($outsider);

        $client->request('POST', '/organization/' . $organization->getId());

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * Suppression d'une organisation qui a une réaffectation active, une
     * annulée et une trace de forçage. Les budgets sont protégés par des clés
     * étrangères RESTRICT : tout doit partir dans le bon ordre.
     */
    public function testOrganizationWithReallocationsCanBeDeleted(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $scenario = $this->reallocatedIncomeScenario();
        $organization = $scenario['organization'];

        $cancelled = (new Reallocation())
            ->setOrganization($organization)
            ->setDecidedAt(new \DateTime('2026-09-01'))
            ->setInstance(ReallocationInstance::GENERAL_ASSEMBLY)
            ->setReason('Ancienne répartition')
            ->setSourceBudget($scenario['source'])
            ->addLine((new ReallocationLine())->setTargetBudget($this->scenarioBudget($organization, 'Sorties', 'sorties-protection'))->setAmount('50.00'));
        $cancelled->setDeletedAt(new \DateTimeImmutable());
        $em->persist($cancelled->getLines()->first()->getTargetBudget());
        $em->persist($cancelled);
        $em->persist(new RevenueProtectionOverride(
            $scenario['source'],
            $scenario['admin'],
            'Don remboursé',
            'Suppression de la transaction',
            new RevenueProtectionResult(-80000, [$cancelled]),
        ));
        $em->flush();
        $organizationId = $organization->getId();

        $token = $this->loginWithCsrfToken($client, $scenario['admin'], 'delete' . $organizationId);
        $client->request('POST', '/organization/' . $organizationId, ['_token' => $token]);

        $this->assertResponseRedirects('/dashboard');
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getFilters()->disable('soft_delete');
        $this->assertNull($em->find(Organization::class, $organizationId));
        $this->assertCount(0, $em->getRepository(Reallocation::class)->findAll());
        $this->assertCount(0, $em->getRepository(ReallocationLine::class)->findAll());
        $this->assertCount(0, $em->getRepository(RevenueProtectionOverride::class)->findAll());
        $this->assertCount(0, $em->getRepository(Budget::class)->findAll());
        $em->getFilters()->enable('soft_delete');
    }

    public function testMemberCanDeleteOrganization(): void
    {
        $client = static::createClient();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Mon organisation');
        $organization->setSlug('mon-organisation-test');
        $organization->setIsActive(true);

        $member = new User();
        $member->setEmail('membre@example.com');
        $member->setPassword('not-checked-by-loginUser');
        $member->setFirstname('Test');

        $organization->addUser($member, OrganizationRole::ADMIN);

        $entityManager->persist($organization);
        $entityManager->persist($member);
        $entityManager->flush();

        $client->loginUser($member);

        $crawler = $client->request('GET', '/' . $organization->getSlug() . '/edit');
        $token = $crawler->filter('#deleteOrganizationModal input[name="_token"]')->attr('value');

        $client->request('POST', '/organization/' . $organization->getId(), [
            '_token' => $token,
        ]);

        $this->assertResponseRedirects('/dashboard');
    }

    public function testNonMemberCannotEditOrganization(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Org cible');
        $organization->setSlug('org-cible-edit-test');
        $organization->setIsActive(true);

        $outsider = new User();
        $outsider->setEmail('outsider-edit@example.com');
        $outsider->setPassword('not-checked-by-loginUser');
        $outsider->setFirstname('Test');

        $em->persist($organization);
        $em->persist($outsider);
        $em->flush();

        $client->loginUser($outsider);

        $client->request('GET', '/' . $organization->getSlug() . '/edit');

        $this->assertResponseStatusCodeSame(403);

        $refreshed = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(Organization::class)
            ->find($organization->getId());

        $this->assertFalse($refreshed->getUsers()->contains($outsider));
    }

    /**
     * Les gardes de template : un rôle ne doit pas voir les boutons des actions
     * qui lui seraient refusées. Le contrôle d'accès reste côté serveur — ceci
     * ne vérifie que l'interface.
     */
    public function testAReaderSeesNoActionButtonOnTheOrganizationPage(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Org boutons');
        $organization->setSlug('org-boutons-lecteur');
        $organization->setIsActive(true);

        $reader = new User();
        $reader->setEmail('lecteur-boutons@example.com');
        $reader->setPassword('not-checked-by-loginUser');
        $reader->setFirstname('Test');
        $organization->addUser($reader, OrganizationRole::READER);

        $em->persist($organization);
        $em->persist($reader);
        $em->flush();

        $client->loginUser($reader);
        $client->request('GET', '/' . $organization->getSlug() . '/budgets');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/budget/new/' . $organization->getId() . '"]');
        $this->assertSelectorNotExists('a[href="/' . $organization->getSlug() . '/invite"]');
        $this->assertSelectorNotExists('a[href="/' . $organization->getSlug() . '/edit"]');
        // La liste des membres reste ouverte à tous.
        $this->assertSelectorExists('a[href="/' . $organization->getSlug() . '/membres"]');
    }

    public function testATreasurerSeesTheBudgetButtonsButNotTheAdminOnes(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Org boutons tresorier');
        $organization->setSlug('org-boutons-tresorier');
        $organization->setIsActive(true);

        $treasurer = new User();
        $treasurer->setEmail('tresorier-boutons@example.com');
        $treasurer->setPassword('not-checked-by-loginUser');
        $treasurer->setFirstname('Test');
        $organization->addUser($treasurer, OrganizationRole::TREASURER);

        $em->persist($organization);
        $em->persist($treasurer);
        $em->flush();

        $client->loginUser($treasurer);
        $client->request('GET', '/' . $organization->getSlug() . '/budgets');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/budget/new/' . $organization->getId() . '"]');
        $this->assertSelectorNotExists('a[href="/' . $organization->getSlug() . '/invite"]');
        $this->assertSelectorNotExists('a[href="/' . $organization->getSlug() . '/edit"]');
    }

    /**
     * Fête encaisse 1 000 € de dons et en donne 800 € à Chauffage, qui
     * dépense 450 € sur 1 000 € prévus. Les réaffectations ne comptent que
     * dans le solde.
     */
    public function testTheOrganizationPageShowsTheKeyFiguresOfEachBudget(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $scenario = $this->reallocatedIncomeScenario();

        $heatingLine = $this->scenarioLine($scenario['target'], 'Fioul', true);
        $em->persist($heatingLine);
        $em->persist($this->scenarioTransaction(450.0, $heatingLine));
        $em->flush();

        $this->startRequestsAs($client, $scenario['treasurer']);
        $crawler = $client->request('GET', '/' . $scenario['organization']->getSlug() . '/budgets');

        $this->assertResponseIsSuccessful();
        $rowOf = fn(string $name) => $crawler->filter('tbody tr')->reduce(fn($tr) => str_contains($tr->text(), $name))->text();

        $party = $rowOf('Fête');
        $this->assertStringContainsString('1 000 € / 1 000 €', $party);
        $this->assertStringContainsString('+200 € dont -800 € réaffectés', $party);

        $heating = $rowOf('Chauffage');
        $this->assertStringContainsString('450 € / 1 000 €', $heating);
        $this->assertStringContainsString('+350 € dont +800 € réaffectés', $heating);
        $this->assertSelectorExists('[aria-valuenow="45"]');
    }

    public function testAnAdminSeesEveryButton(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $organization = new Organization();
        $organization->setName('Org boutons admin');
        $organization->setSlug('org-boutons-admin');
        $organization->setIsActive(true);

        $admin = new User();
        $admin->setEmail('admin-boutons@example.com');
        $admin->setPassword('not-checked-by-loginUser');
        $admin->setFirstname('Test');
        $organization->addUser($admin, OrganizationRole::ADMIN);

        $em->persist($organization);
        $em->persist($admin);
        $em->flush();

        $client->loginUser($admin);
        $client->request('GET', '/' . $organization->getSlug() . '/budgets');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('a[href="/budget/new/' . $organization->getId() . '"]');
        $this->assertSelectorExists('a[href="/' . $organization->getSlug() . '/invite"]');
        $this->assertSelectorExists('a[href="/' . $organization->getSlug() . '/edit"]');
    }

    // ------------------------------------------------------------------
    // Identité administrative : enregistrement depuis les deux formulaires
    // ------------------------------------------------------------------

    /**
     * Les numéros sont saisis comme on les recopie d'un document : espaces
     * insécables (U+202F, l'espace fine des traitements de texte), points,
     * RNA en minuscules. Ils sont enregistrés sous leur forme normalisée.
     */
    public function testCreatingAnOrganizationSavesItsNormalizedIdentity(): void
    {
        $client = static::createClient();
        $this->logInNewUser($client, 'createur-identite@example.com');

        $crawler = $client->request('GET', '/organisation/new');
        $form = $crawler->selectButton('Enregistrer')->form([
            'organization[name]' => 'Association identité création',
            'organization[siren]' => "552\u{202F}032\u{202F}534",
            'organization[siret]' => '552.032.534.00703',
            'organization[rna]' => 'w751-234-567',
            'organization[acronym]' => 'AIC',
            'organization[address]' => '17 BD HAUSSMANN',
            'organization[addressComplement]' => 'Bâtiment B',
            'organization[postalCode]' => '75009',
            'organization[city]' => 'PARIS',
            'organization[legalCategoryCode]' => '5599',
        ]);
        $client->submit($form);

        $this->assertResponseRedirects('/dashboard');
        $this->assertSame([
            'siren' => '552032534',
            'siret' => '55203253400703',
            'rna' => 'W751234567',
            'acronym' => 'AIC',
            'address' => '17 BD HAUSSMANN',
            'addressComplement' => 'Bâtiment B',
            'postalCode' => '75009',
            'city' => 'PARIS',
            'legalCategoryCode' => '5599',
        ], $this->identityOf($this->reloadOrganization('Association identité création')));
    }

    /**
     * Rien n'est obligatoire : une organisation peut être créée sans aucune
     * fiche d'identité, et les champs laissés vides sont enregistrés à null
     * (pas en chaîne vide).
     */
    public function testAnOrganizationWithoutIdentityIsAccepted(): void
    {
        $client = static::createClient();
        $this->logInNewUser($client, 'createur-sans-siren@example.com');

        $crawler = $client->request('GET', '/organisation/new');
        $client->submit($crawler->selectButton('Enregistrer')->form([
            'organization[name]' => 'Association sans SIREN',
        ]));

        $this->assertResponseRedirects('/dashboard');
        $this->assertSame(
            array_fill_keys(array_keys($this->identityOf(new Organization())), null),
            $this->identityOf($this->reloadOrganization('Association sans SIREN')),
        );
    }

    /**
     * Modification : le SIREN change, et le SIRET est vidé, ce qui signifie
     * « l'adresse est celle du siège ». Il doit devenir null.
     */
    public function testEditingAnOrganizationUpdatesItsIdentity(): void
    {
        $client = static::createClient();
        $organization = $this->organizationAdministeredBy($client, 'org-identite-modif', 'admin-identite-modif@example.com');

        $crawler = $client->request('GET', '/org-identite-modif/edit');
        $client->submit($crawler->selectButton('Mettre à jour l\'organisation')->form([
            'organization[siren]' => '479 417 222',
            'organization[siret]' => '',
            'organization[city]' => 'LYON',
        ]));

        $this->assertResponseRedirects('/dashboard');
        $identity = $this->identityOf($this->reloadOrganization($organization->getName()));
        $this->assertSame('479417222', $identity['siren']);
        $this->assertNull($identity['siret']);
        $this->assertSame('LYON', $identity['city']);
        // Un champ que l'on n'a pas touché garde sa valeur.
        $this->assertSame('W751234567', $identity['rna']);
    }

    /**
     * Une saisie invalide : le formulaire est réaffiché (422), le message
     * apparaît sous le bon champ, et rien n'est enregistré.
     *
     * @param array<string, string> $values
     */
    #[DataProvider('invalidIdentityProvider')]
    public function testAnInvalidIdentityIsRefusedWithItsMessage(array $values, string $field, string $message): void
    {
        $client = static::createClient();
        $organization = $this->organizationAdministeredBy($client, 'org-identite-invalide', 'admin-identite-invalide@example.com');

        $crawler = $client->request('GET', '/org-identite-invalide/edit');
        $fields = [];
        foreach ($values as $name => $value) {
            $fields['organization[' . $name . ']'] = $value;
        }
        $client->submit($crawler->selectButton('Mettre à jour l\'organisation')->form($fields));

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('#organization_' . $field . '.is-invalid');
        $this->assertAnySelectorTextContains('.invalid-feedback', $message);

        // La base n'a pas bougé.
        $this->assertSame('552032534', $this->identityOf($this->reloadOrganization($organization->getName()))['siren']);
    }

    public static function invalidIdentityProvider(): iterable
    {
        yield 'SIREN avec une faute de frappe' => [
            ['siren' => '552 032 535'], 'siren', 'Ce numéro SIREN n\'est pas valide',
        ];
        // Le formulaire ne retire que les séparateurs : la lettre reste, et
        // la validation la signale au lieu de l'effacer en silence.
        yield 'SIREN avec une lettre' => [
            ['siren' => '55203253A'], 'siren', 'Ce numéro SIREN n\'est pas valide',
        ];
        yield 'SIRET d\'une autre entreprise' => [
            ['siret' => '47941722200029'], 'siret', 'Ce SIRET ne correspond pas au SIREN saisi',
        ];
        yield 'RNA mal formé' => [
            ['rna' => 'W12'], 'rna', 'Ce numéro RNA n\'est pas valide',
        ];
    }

    /** Un utilisateur connecté, sans organisation. */
    private function logInNewUser(KernelBrowser $client, string $email): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $em->persist($user);
        $em->flush();

        $client->loginUser($user);

        return $user;
    }

    /** Une organisation avec une fiche d'identité complète, et son administrateur connecté. */
    private function organizationAdministeredBy(KernelBrowser $client, string $slug, string $email): Organization
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $organization = (new Organization())
            ->setName('Organisation ' . $slug)
            ->setSlug($slug)
            ->setIsActive(true)
            ->setSiren('552032534')
            ->setSiret('55203253400703')
            ->setRna('W751234567')
            ->setCity('PARIS');
        $admin = $this->logInNewUser($client, $email);
        $organization->addUser($admin, OrganizationRole::ADMIN);
        $em->persist($organization);
        $em->flush();

        return $organization;
    }

    /**
     * Relit l'organisation en base, et non dans la mémoire de Doctrine : on
     * vérifie ce qui a vraiment été enregistré.
     */
    private function reloadOrganization(string $name): Organization
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $organization = $em->getRepository(Organization::class)->findOneBy(['name' => $name]);
        $this->assertNotNull($organization, "Organisation « $name » introuvable");

        return $organization;
    }

    /** @return array<string, ?string> */
    private function identityOf(Organization $organization): array
    {
        return [
            'siren' => $organization->getSiren(),
            'siret' => $organization->getSiret(),
            'rna' => $organization->getRna(),
            'acronym' => $organization->getAcronym(),
            'address' => $organization->getAddress(),
            'addressComplement' => $organization->getAddressComplement(),
            'postalCode' => $organization->getPostalCode(),
            'city' => $organization->getCity(),
            'legalCategoryCode' => $organization->getLegalCategoryCode(),
        ];
    }
}
