<?php

namespace App\Repository;

use App\Entity\User;
use App\Repository\Trait\SearchesTextFieldsTrait;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    use SearchesTextFieldsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function findOneByEmailChangeToken(string $token): ?User
    {
        return $this->findOneBy(['emailChangeToken' => $token]);
    }

    /**
     * Un administrateur de l'instance (ROLE_ADMIN), s'il en existe un.
     *
     * Les rôles sont stockés en JSON : la recherche porte sur le texte, entre
     * guillemets pour ne pas confondre ROLE_ADMIN avec ROLE_ADMIN_QUELQUECHOSE.
     */
    public function findOneInstanceAdmin(): ?User
    {
        return $this->createQueryBuilder('u')
            ->where('u.roles LIKE :role')
            ->setParameter('role', '%"ROLE_ADMIN"%')
            ->orderBy('u.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Recherche un compte par email, prénom ou nom.
     *
     * @return User[]
     */
    public function search(?string $term): array
    {
        return $this->searchQueryBuilder($term, ['email', 'firstname', 'lastname'], 'u')
            ->getQuery()
            ->getResult();
    }
}
