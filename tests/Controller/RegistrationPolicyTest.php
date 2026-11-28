<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Enum\RegistrationPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Qui peut se créer un compte, selon la politique d'inscription réglée dans
 * « Paramètres de l'instance ».
 */
final class RegistrationPolicyTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
    }

    private function setPolicy(RegistrationPolicy $policy, ?string $contactEmail = null): void
    {
        $this->entityManager->persist((new InstanceSettings())
            ->setRegistrationPolicy($policy)
            ->setContactEmail($contactEmail));
        $this->entityManager->flush();
    }

    private function registeredAccount(string $email): ?User
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    // ─── Ouvertes (le comportement d'avant les réglages) ───

    public function testByDefaultAnyoneCanRegister(): void
    {
        $this->client->request('GET', '/register');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="registration_form"]');
    }

    public function testByDefaultTheLoginPageOffersToCreateAnAccount(): void
    {
        $this->client->request('GET', '/login');

        $this->assertSelectorExists('a[href="/register"]');
    }

    // ─── Fermées ───

    public function testWhenClosedTheRegisterPageExplainsWhyAndShowsNoForm(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('GET', '/register');

        $this->assertResponseStatusCodeSame(403);
        $this->assertSelectorTextContains('h1', 'Les inscriptions sont fermées');
        $this->assertSelectorNotExists('form[name="registration_form"]');
    }

    /** Sans formulaire affiché, un envoi forgé ne doit pas passer non plus. */
    public function testWhenClosedAPostedFormCreatesNoAccount(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('POST', '/register', ['registration_form' => [
            'email' => 'intrus@example.com',
            'plainPassword' => ['first' => 'motdepasse', 'second' => 'motdepasse'],
        ]]);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->registeredAccount('intrus@example.com'));
    }

    public function testWhenClosedThePageGivesTheContactAddressIfThereIsOne(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED, 'contact@lilas.example');

        $this->client->request('GET', '/register');

        $this->assertSelectorExists('a[href="mailto:contact@lilas.example"]');
    }

    public function testWhenClosedTheLoginPageNoLongerOffersToCreateAnAccount(): void
    {
        $this->setPolicy(RegistrationPolicy::CLOSED);

        $this->client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href="/register"]');
    }
}
