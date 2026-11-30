<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\AccountCreator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * La création d'un compte avec mot de passe, partagée par `app:create-user`
 * et l'assistant d'installation.
 */
final class AccountCreatorTest extends KernelTestCase
{
    private AccountCreator $creator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->creator = static::getContainer()->get(AccountCreator::class);
    }

    public function testItCreatesAStoredAccountWithAHashedPassword(): void
    {
        $user = $this->creator->create('marie@example.com', 'Motdepasse-solide', firstname: 'Marie', roles: ['ROLE_ADMIN']);

        $stored = static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => 'marie@example.com']);
        $this->assertSame($user, $stored);
        $this->assertSame('Marie', $stored->getFirstname());
        $this->assertContains('ROLE_ADMIN', $stored->getRoles());
        $this->assertTrue($stored->isVerified());
        $this->assertNotSame('Motdepasse-solide', $stored->getPassword());
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($stored, 'Motdepasse-solide'));
    }

    /** ROLE_USER est ajouté par User::getRoles() : inutile de le stocker. */
    public function testRoleUserIsNotStored(): void
    {
        $user = $this->creator->create('membre@example.com', 'Motdepasse-solide', roles: ['ROLE_USER']);

        $this->assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testAnUnverifiedAccountCanBeCreated(): void
    {
        $this->assertFalse($this->creator->create('a-verifier@example.com', 'Motdepasse-solide', verified: false)->isVerified());
    }

    public function testAnExistingAddressIsRefused(): void
    {
        $this->creator->create('double@example.com', 'Motdepasse-solide');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Un compte existe déjà avec l\'adresse double@example.com.');

        $this->creator->create('double@example.com', 'Autre-mot-de-passe');
    }

    public function testAnInvalidAddressIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->creator->create('pas-une-adresse', 'Motdepasse-solide');
    }
}
