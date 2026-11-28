<?php

namespace App\Repository;

use App\Entity\Invitation;
use App\Entity\Organization;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }
    
    public function findPendingByEmailAndOrga(string $email, Organization $org): ?Invitation
    {
        return $this->createQueryBuilder('i')
            ->where('i.email = :email')
            ->andWhere('i.organisation = :org')
            ->andWhere('i.status = :status')
            ->andWhere('i.expires_at > :now')
            ->setParameter('email', $email)
            ->setParameter('org', $org)
            ->setParameter('status', Invitation::STATUS_PENDING)
            ->setParameter('now', new \DateTimeImmutable())
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * L'invitation encore valable (en attente, non expirée) que désigne le
     * jeton en clair du lien. Seul son hash est en base.
     */
    public function findPendingByToken(string $token): ?Invitation
    {
        $invitation = $this->findOneBy(['hashedToken' => hash('sha256', $token)]);

        return $invitation?->isPending() ? $invitation : null;
    }
}
