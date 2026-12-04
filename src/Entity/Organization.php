<?php

namespace App\Entity;

use App\Enum\OrganizationRole;
use App\Repository\OrganizationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\Trait\TraceableTrait;
use App\Validator\Siren;
use App\Validator\SirenSiretFormat;
use App\Validator\Siret;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: OrganizationRepository::class)]
class Organization
{
    use TraceableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private bool $is_active;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $description = null;

    // Fiche d'identité : tout est facultatif. Les valeurs peuvent venir de
    // l'API Recherche d'entreprises, mais ce sont des copies modifiables :
    // l'API n'est jamais rappelée à l'affichage.

    /** Pas d'unicité : deux organisations peuvent déclarer le même numéro. */
    #[ORM\Column(length: 9, nullable: true)]
    #[Siren]
    private ?string $siren = null;

    /**
     * Vide : l'adresse enregistrée est celle du siège. Renseigné : c'est
     * celle de cet établissement, qui n'est pas forcément le siège.
     */
    #[ORM\Column(length: 14, nullable: true)]
    #[Siret]
    private ?string $siret = null;

    /** Répertoire national des associations : W suivi de 9 caractères. */
    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Regex(
        pattern: '/^W[0-9A-Z]{9}$/',
        message: 'Ce numéro RNA n\'est pas valide : il commence par W, suivi de 9 chiffres ou lettres (par exemple W751234567).',
    )]
    private ?string $rna = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'Le sigle ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $acronym = null;

    /** Numéro et voie, sur une ligne. */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'L\'adresse ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $address = null;

    /** Bâtiment, boîte postale, lieu-dit… */
    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255, maxMessage: 'Le complément d\'adresse ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $addressComplement = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Length(max: 10, maxMessage: 'Le code postal ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $postalCode = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'La ville ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $city = null;

    /**
     * Catégorie juridique de l'Insee, sur 4 chiffres (9220 : association
     * déclarée). Pas de champ de saisie : seule l'API la renseigne.
     */
    #[ORM\Column(length: 4, nullable: true)]
    private ?string $legalCategoryCode = null;

    /**
     * @var Collection<int, Budget>
     */
    #[ORM\OneToMany(targetEntity: Budget::class, mappedBy: 'organization', cascade: ['remove'])]
    private Collection $budgets;

    /**
     * Uniquement pour la suppression en cascade : sans elle, supprimer
     * l'organisation tenterait d'effacer des budgets encore référencés par
     * des réaffectations (clés étrangères en RESTRICT).
     *
     * @var Collection<int, Reallocation>
     */
    #[ORM\OneToMany(targetEntity: Reallocation::class, mappedBy: 'organization', cascade: ['remove'])]
    private Collection $reallocations;



    /**
     * @var Collection<int, OrganizationMembership>
     */
    #[ORM\OneToMany(
        targetEntity: OrganizationMembership::class,
        mappedBy: 'organization',
        cascade: ['persist', 'remove'],
        orphanRemoval: true
    )]
    private Collection $memberships;

    #[ORM\Column(length: 255, unique: true)]
    private ?string $slug = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $picture = null;

    /**
     * @var Collection<int, Invitation>
     */
    #[ORM\OneToMany(targetEntity: Invitation::class, mappedBy: 'organisation', cascade: ['remove'])]
    private Collection $invitations;

    public function __construct()
    {
        $this->budgets = new ArrayCollection();
        $this->reallocations = new ArrayCollection();
        $this->memberships = new ArrayCollection();
        $this->is_active = true;
        $this->invitations = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function isActive(): ?bool
    {
        return $this->is_active;
    }

    public function setIsActive(bool $is_active): static
    {
        $this->is_active = $is_active;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * @return Collection<int, Budget>
     */
    public function getBudgets(): Collection
    {
        return $this->budgets;
    }

    public function addBudget(Budget $budget): static
    {
        if (!$this->budgets->contains($budget)) {
            $this->budgets->add($budget);
            $budget->setOrganization($this);
        }

        return $this;
    }

    public function removeBudget(Budget $budget): static
    {
        if ($this->budgets->removeElement($budget)) {
            // set the owning side to null (unless already changed)
            if ($budget->getOrganization() === $this) {
                $budget->setOrganization(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, OrganizationMembership>
     */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    public function getMembershipFor(User $user): ?OrganizationMembership
    {
        foreach ($this->memberships as $membership) {
            if ($membership->getUser() === $user) {
                return $membership;
            }
        }

        return null;
    }

    public function addMembership(OrganizationMembership $membership): static
    {
        if (!$this->memberships->contains($membership)) {
            $this->memberships->add($membership);
            $membership->setOrganization($this);
        }

        return $this;
    }

    public function removeMembership(OrganizationMembership $membership): static
    {
        $this->memberships->removeElement($membership);

        return $this;
    }

    /**
     * Compatibilité : la liste des membres, dérivée des appartenances.
     * Attention, c'est une copie : la modifier n'a aucun effet.
     *
     * @return Collection<int, User>
     */
    public function getUsers(): Collection
    {
        return $this->memberships->map(
            fn(OrganizationMembership $membership) => $membership->getUser()
        );
    }

    public function addUser(User $user, OrganizationRole $role = OrganizationRole::READER): static
    {
        if (null !== $this->getMembershipFor($user)) {
            return $this;
        }

        $membership = new OrganizationMembership($this, $user, $role);
        $this->addMembership($membership);
        $user->addMembership($membership);

        return $this;
    }

    public function removeUser(User $user): static
    {
        $membership = $this->getMembershipFor($user);

        if (null !== $membership) {
            $this->removeMembership($membership);
            $user->removeMembership($membership);
        }

        return $this;
    }

    public function getSiren(): ?string
    {
        return $this->siren;
    }

    public function setSiren(?string $siren): static
    {
        $this->siren = $siren;

        return $this;
    }

    public function getSiret(): ?string
    {
        return $this->siret;
    }

    public function setSiret(?string $siret): static
    {
        $this->siret = $siret;

        return $this;
    }

    public function getRna(): ?string
    {
        return $this->rna;
    }

    public function setRna(?string $rna): static
    {
        $this->rna = $rna;

        return $this;
    }

    public function getAcronym(): ?string
    {
        return $this->acronym;
    }

    public function setAcronym(?string $acronym): static
    {
        $this->acronym = $acronym;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): static
    {
        $this->address = $address;

        return $this;
    }

    public function getAddressComplement(): ?string
    {
        return $this->addressComplement;
    }

    public function setAddressComplement(?string $addressComplement): static
    {
        $this->addressComplement = $addressComplement;

        return $this;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = $postalCode;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getLegalCategoryCode(): ?string
    {
        return $this->legalCategoryCode;
    }

    public function setLegalCategoryCode(?string $legalCategoryCode): static
    {
        $this->legalCategoryCode = $legalCategoryCode;

        return $this;
    }

    /**
     * Un SIRET, c'est le SIREN suivi du numéro de l'établissement : ses
     * 9 premiers chiffres doivent être le SIREN de l'organisation. La règle
     * porte sur deux propriétés, d'où un Callback plutôt qu'une contrainte
     * posée sur l'une d'elles.
     */
    #[Assert\Callback]
    public function validateSiretMatchesSiren(ExecutionContextInterface $context): void
    {
        // Un SIRET vide ou mal formé : rien à comparer, et la contrainte
        // Siret a déjà signalé la mauvaise forme.
        if (null === $this->siret || '' === $this->siret || !SirenSiretFormat::isValidSiret($this->siret)) {
            return;
        }

        if (null === $this->siren || '' === $this->siren) {
            $context->buildViolation('Saisissez aussi le SIREN : ce sont les 9 premiers chiffres du SIRET.')
                ->atPath('siret')
                ->addViolation();

            return;
        }

        if (!str_starts_with($this->siret, $this->siren)) {
            $context->buildViolation('Ce SIRET ne correspond pas au SIREN saisi : ses 9 premiers chiffres doivent être le SIREN.')
                ->atPath('siret')
                ->addViolation();
        }
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getPicture(): ?string
    {
        return $this->picture;
    }

    public function setPicture(?string $picture): static
    {
        $this->picture = $picture;

        return $this;
    }

    /**
     * @return Collection<int, Invitation>
     */
    public function getInvitations(): Collection
    {
        return $this->invitations;
    }

    public function addInvitation(Invitation $invitation): static
    {
        if (!$this->invitations->contains($invitation)) {
            $this->invitations->add($invitation);
            $invitation->setOrganisation($this);
        }

        return $this;
    }

    public function removeInvitation(Invitation $invitation): static
    {
        if ($this->invitations->removeElement($invitation)) {
            // set the owning side to null (unless already changed)
            if ($invitation->getOrganisation() === $this) {
                $invitation->setOrganisation(null);
            }
        }

        return $this;
    }
}
