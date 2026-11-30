<?php

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte avec son mot de passe, partagé par `app:create-user` et
 * l'assistant d'installation : une seule règle pour l'adresse, le doublon
 * et le hachage.
 *
 * (Le back-office passe ailleurs : il crée des comptes sans mot de passe,
 * choisi ensuite par la personne via un lien.)
 */
final class AccountCreator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $userRepository,
        private UserPasswordHasherInterface $passwordHasher,
    ) {}

    /**
     * @param list<string> $roles
     *
     * @throws \InvalidArgumentException si l'adresse n'est pas valide
     * @throws \DomainException          si un compte existe déjà avec cette adresse
     */
    public function create(
        string $email,
        string $plainPassword,
        ?string $firstname = null,
        bool $verified = true,
        array $roles = [],
    ): User {
        if (!filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(sprintf('"%s" n\'est pas une adresse e-mail valide.', $email));
        }

        if ($this->userRepository->findOneBy(['email' => $email])) {
            throw new \DomainException(sprintf('Un compte existe déjà avec l\'adresse %s.', $email));
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstname($firstname);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->setIsVerified($verified);
        // ROLE_USER est déjà ajouté par User::getRoles(), inutile de le stocker.
        $user->setRoles(array_values(array_diff($roles, ['ROLE_USER'])));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
