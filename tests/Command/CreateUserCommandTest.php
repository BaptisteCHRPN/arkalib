<?php

namespace App\Tests\Command;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * `app:create-user`. Ces tests figent son comportement avant que la création
 * de compte n'en soit sortie (AccountCreator), pour la partager avec
 * l'assistant d'installation : ils doivent rester verts après.
 */
final class CreateUserCommandTest extends KernelTestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->tester = new CommandTester((new Application(self::$kernel))->find('app:create-user'));
    }

    private function account(string $email): ?User
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->getRepository(User::class)->findOneBy(['email' => $email]);
    }

    public function testItCreatesAnAdmin(): void
    {
        $this->tester->execute(['email' => 'admin@example.com', 'password' => 'Motdepasse123', 'verified' => 'true', 'role' => 'admin']);

        $this->assertSame(Command::SUCCESS, $this->tester->getStatusCode());
        $user = $this->account('admin@example.com');
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
        $this->assertTrue($user->isVerified());
        $this->assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 'Motdepasse123'));
    }

    public function testByDefaultItCreatesAVerifiedMember(): void
    {
        $this->tester->execute(['email' => 'membre@example.com', 'password' => 'Motdepasse123']);

        $user = $this->account('membre@example.com');
        $this->assertSame(['ROLE_USER'], $user->getRoles());
        $this->assertTrue($user->isVerified());
    }

    /** Le prénom est obligatoire dans l'application : la commande peut le donner. */
    public function testTheFirstnameCanBeGiven(): void
    {
        $this->tester->execute(['email' => 'marie@example.com', 'password' => 'Motdepasse123', '--firstname' => 'Marie']);

        $this->assertSame('Marie', $this->account('marie@example.com')->getFirstname());
    }

    public function testAnExistingAddressIsRefused(): void
    {
        $this->tester->execute(['email' => 'double@example.com', 'password' => 'Motdepasse123']);
        $this->tester->execute(['email' => 'double@example.com', 'password' => 'Autre123']);

        $this->assertSame(Command::FAILURE, $this->tester->getStatusCode());
        $this->assertStringContainsString('existe déjà', $this->tester->getDisplay());
    }

    public function testAnInvalidAddressIsRefused(): void
    {
        $this->tester->execute(['email' => 'pas-une-adresse', 'password' => 'Motdepasse123']);

        $this->assertSame(Command::INVALID, $this->tester->getStatusCode());
        $this->assertNull($this->account('pas-une-adresse'));
    }

    public function testAnUnknownRoleIsRefused(): void
    {
        $this->tester->execute(['email' => 'role@example.com', 'password' => 'Motdepasse123', 'verified' => 'true', 'role' => 'pirate']);

        $this->assertSame(Command::INVALID, $this->tester->getStatusCode());
        $this->assertNull($this->account('role@example.com'));
    }
}
