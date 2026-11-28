<?php

namespace App\Tests\Security\Voter;

use App\Entity\InstanceSettings;
use App\Entity\User;
use App\Enum\OrganizationCreationPolicy;
use App\Security\Voter\OrganizationCreationVoter;
use App\Service\InstanceSettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class OrganizationCreationVoterTest extends TestCase
{
    /** Le gestionnaire d'entités est un « stub » qui renvoie la politique voulue. */
    private function voter(OrganizationCreationPolicy $policy): OrganizationCreationVoter
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn(
            (new InstanceSettings())->setOrganizationCreationPolicy($policy)
        );

        return new OrganizationCreationVoter(new InstanceSettingsProvider($entityManager, new NullLogger()));
    }

    private function tokenFor(array $roles = []): UsernamePasswordToken
    {
        $user = new User();
        $user->setEmail('membre@example.com');
        $user->setRoles($roles);

        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private function vote(OrganizationCreationPolicy $policy, UsernamePasswordToken|NullToken $token): int
    {
        return $this->voter($policy)->vote($token, null, [OrganizationCreationVoter::CREATE]);
    }

    public function testEveryMemberCanCreateByDefault(): void
    {
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(OrganizationCreationPolicy::EVERYONE, $this->tokenFor()));
    }

    /** Administrateur de l'instance = ROLE_ADMIN, pas administrateur d'une association. */
    public function testOnlyInstanceAdminsCanCreateWhenSoSet(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(OrganizationCreationPolicy::INSTANCE_ADMINS, $this->tokenFor()));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(OrganizationCreationPolicy::INSTANCE_ADMINS, $this->tokenFor(['ROLE_ADMIN'])));
    }

    public function testAVisitorCannotCreate(): void
    {
        $this->assertSame(VoterInterface::ACCESS_DENIED, $this->vote(OrganizationCreationPolicy::EVERYONE, new NullToken()));
    }

    public function testTheVoterAbstainsOnOtherAttributes(): void
    {
        $this->assertSame(
            VoterInterface::ACCESS_ABSTAIN,
            $this->voter(OrganizationCreationPolicy::EVERYONE)->vote($this->tokenFor(), null, ['ORGANIZATION_VIEW']),
        );
    }
}
