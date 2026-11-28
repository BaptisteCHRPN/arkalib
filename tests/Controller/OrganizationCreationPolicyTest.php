<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Entity\Organization;
use App\Entity\User;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\OrganizationRole;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Qui peut créer une organisation, selon le réglage de l'instance.
 */
final class OrganizationCreationPolicyTest extends WebTestCase
{
    private const NEW_ORGANIZATION = '/organisation/new';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function onlyInstanceAdmins(): void
    {
        $this->entityManager->persist((new InstanceSettings())
            ->setOrganizationCreationPolicy(OrganizationCreationPolicy::INSTANCE_ADMINS));
        $this->entityManager->flush();
    }

    private function loginAs(array $roles = []): User
    {
        $user = new User();
        $user->setEmail('membre@example.com');
        $user->setPassword('not-checked-by-loginUser');
        $user->setFirstname('Test');
        $user->setRoles($roles);
        $user->setIsVerified(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->client->loginUser($user);

        return $user;
    }

    public function testByDefaultAMemberCanCreateAnOrganization(): void
    {
        $this->loginAs();

        $this->client->request('GET', self::NEW_ORGANIZATION);

        $this->assertResponseIsSuccessful();
    }

    public function testOnlyInstanceAdminsCanCreateWhenSoSet(): void
    {
        $this->onlyInstanceAdmins();
        $this->loginAs();

        $this->client->request('GET', self::NEW_ORGANIZATION);

        $this->assertResponseStatusCodeSame(403);
    }

    /**
     * Être administrateur d'une association ne suffit pas : le réglage vise
     * les administrateurs de l'instance (ROLE_ADMIN).
     */
    public function testAnAssociationAdminIsNotAnInstanceAdmin(): void
    {
        $this->onlyInstanceAdmins();
        $user = $this->loginAs();
        $organization = (new Organization())->setName('Les Lilas')->setSlug('les-lilas')->setIsActive(true);
        $organization->addUser($user, OrganizationRole::ADMIN);
        $this->entityManager->persist($organization);
        $this->entityManager->flush();

        $this->client->request('GET', self::NEW_ORGANIZATION);

        $this->assertResponseStatusCodeSame(403);
    }

    public function testAnInstanceAdminCanStillCreate(): void
    {
        $this->onlyInstanceAdmins();
        $this->loginAs(['ROLE_ADMIN']);

        $this->client->request('GET', self::NEW_ORGANIZATION);

        $this->assertResponseIsSuccessful();
    }

    /** Sans organisation : le lien du menu et le bouton du tableau de bord. */
    public function testTheLinksAreHiddenFromWhoCannotCreate(): void
    {
        $this->onlyInstanceAdmins();
        $this->loginAs();

        $this->client->request('GET', '/dashboard');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="' . self::NEW_ORGANIZATION . '"]');
        $this->assertSelectorTextContains('main', 'Demandez à une organisation de vous inviter');
    }

    /** Avec une organisation : le « + » à côté de « Mes organisations ». */
    public function testThePlusLinkIsHiddenForAMemberOfAnOrganization(): void
    {
        $this->onlyInstanceAdmins();
        $user = $this->loginAs();
        $organization = (new Organization())->setName('Les Lilas')->setSlug('les-lilas')->setIsActive(true);
        $organization->addUser($user, OrganizationRole::READER);
        $this->entityManager->persist($organization);
        $this->entityManager->flush();

        $this->client->request('GET', '/dashboard');

        $this->assertSelectorNotExists('a[href="' . self::NEW_ORGANIZATION . '"]');
    }

    public function testByDefaultTheLinksAreThere(): void
    {
        $this->loginAs();

        $this->client->request('GET', '/dashboard');

        $this->assertSelectorExists('a[href="' . self::NEW_ORGANIZATION . '"]');
    }
}
