<?php

namespace App\Tests\Security;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Security\UserChecker;
use App\Service\InstanceSettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class UserCheckerTest extends TestCase
{
    /**
     * Le gestionnaire d'entités est un « stub » : il renvoie la ligne de
     * réglages voulue, sans base de données.
     */
    private function checker(bool $verificationRequired = true): UserChecker
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn(
            (new InstanceSettings())->setEmailVerificationRequired($verificationRequired)
        );

        return new UserChecker(new InstanceSettingsProvider($entityManager, new NullLogger()));
    }

    private function unverifiedUser(): User
    {
        $user = new User();
        $user->setEmail('pas-verifie@example.com');
        $user->setIsVerified(false);

        return $user;
    }

    public function testUnverifiedUserCannotAuthenticate(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessageMatches('/n\'est pas encore vérifié/');

        $this->checker()->checkPreAuth($this->unverifiedUser());
    }

    /**
     * Vérification non exigée : le compte reste marqué non vérifié (ce qui est
     * vrai), mais la connexion n'est plus refusée pour autant.
     */
    public function testUnverifiedUserCanAuthenticateWhenVerificationIsNotRequired(): void
    {
        $this->checker(verificationRequired: false)->checkPreAuth($this->unverifiedUser());

        $this->expectNotToPerformAssertions();
    }

    public function testVerifiedUserCanAuthenticate(): void
    {
        $user = new User();
        $user->setEmail('verifie@example.com');
        $user->setIsVerified(true);

        $this->checker()->checkPreAuth($user);

        // checkPreAuth() ne retourne rien : le seul comportement observable est
        // « aucune exception levée ». On l'affirme explicitement pour que le test
        // ne soit pas considéré comme « risqué » (sans assertion) par PHPUnit.
        $this->expectNotToPerformAssertions();
    }

    public function testCheckerIgnoresUsersThatAreNotAppUsers(): void
    {
        // Un utilisateur d'un autre provider (ex. in_memory) n'a pas de notion
        // de vérification d'email : le checker doit le laisser passer.
        $this->checker()->checkPreAuth(new InMemoryUser('autre@example.com', null));

        $this->expectNotToPerformAssertions();
    }

    public function testCheckPostAuthDoesNothing(): void
    {
        // Même un compte non vérifié ne doit pas être bloqué en post-auth :
        // toute la logique est dans checkPreAuth().
        $this->checker()->checkPostAuth($this->unverifiedUser());

        $this->expectNotToPerformAssertions();
    }
}
