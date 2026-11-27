<?php

namespace App\Entity;

use App\Entity\Trait\TraceableTrait;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\RegistrationPolicy;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Les choix de l'exploitant de l'instance : identité, politique d'accès,
 * expéditeur des e-mails.
 *
 * Le technique (base, serveur d'e-mails, secret) reste dans `.env.local` :
 * ici ne vit que ce qu'un administrateur peut régler depuis une page web.
 *
 * Une seule ligne par instance. L'identifiant est fixé plutôt que généré : une
 * seconde insertion échoue sur la clé primaire au lieu de créer un doublon
 * qu'il faudrait ensuite départager. Tant que la ligne n'existe pas, on lit
 * une instance neuve (voir InstanceSettingsProvider), dont les valeurs par
 * défaut reproduisent le comportement d'Arkalib d'avant les réglages.
 */
#[ORM\Entity]
#[ORM\Table(name: 'instance_settings')]
class InstanceSettings
{
    use TraceableTrait;

    public const SINGLETON_ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::SINGLETON_ID;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Donnez un nom à l\'instance.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private string $name = 'Arkalib';

    /** Le slogan du panneau des pages de compte (auth_base.html.twig). */
    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le slogan ne peut pas être vide.')]
    #[Assert\Length(max: 255, maxMessage: 'Le slogan ne doit pas dépasser {{ limit }} caractères.')]
    private string $tagline = 'Les budgets de votre association, sans jargon comptable.';

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    #[Assert\Length(max: 180)]
    private ?string $contactEmail = null;

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Timezone(message: 'Ce fuseau horaire n\'existe pas.')]
    private string $timezone = 'Europe/Paris';

    #[ORM\Column(length: 20, enumType: RegistrationPolicy::class)]
    private RegistrationPolicy $registrationPolicy = RegistrationPolicy::OPEN;

    #[ORM\Column]
    private bool $emailVerificationRequired = true;

    #[ORM\Column(length: 20, enumType: OrganizationCreationPolicy::class)]
    private OrganizationCreationPolicy $organizationCreationPolicy = OrganizationCreationPolicy::EVERYONE;

    /** Null : on garde MAILER_FROM_NAME, la valeur technique de `.env`. */
    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'Le nom d\'expéditeur ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $senderName = null;

    /** Null : on garde MAILER_FROM_ADDRESS, la valeur technique de `.env`. */
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    #[Assert\Length(max: 180)]
    private ?string $senderEmail = null;

    /** Fin de l'assistant d'installation. Null tant qu'il n'a pas été mené à terme. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $installedAt = null;

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getTagline(): string
    {
        return $this->tagline;
    }

    public function setTagline(string $tagline): static
    {
        $this->tagline = $tagline;

        return $this;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function setContactEmail(?string $contactEmail): static
    {
        $this->contactEmail = $contactEmail;

        return $this;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): static
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getRegistrationPolicy(): RegistrationPolicy
    {
        return $this->registrationPolicy;
    }

    public function setRegistrationPolicy(RegistrationPolicy $registrationPolicy): static
    {
        $this->registrationPolicy = $registrationPolicy;

        return $this;
    }

    public function isEmailVerificationRequired(): bool
    {
        return $this->emailVerificationRequired;
    }

    public function setEmailVerificationRequired(bool $emailVerificationRequired): static
    {
        $this->emailVerificationRequired = $emailVerificationRequired;

        return $this;
    }

    public function getOrganizationCreationPolicy(): OrganizationCreationPolicy
    {
        return $this->organizationCreationPolicy;
    }

    public function setOrganizationCreationPolicy(OrganizationCreationPolicy $organizationCreationPolicy): static
    {
        $this->organizationCreationPolicy = $organizationCreationPolicy;

        return $this;
    }

    public function getSenderName(): ?string
    {
        return $this->senderName;
    }

    public function setSenderName(?string $senderName): static
    {
        $this->senderName = $senderName;

        return $this;
    }

    public function getSenderEmail(): ?string
    {
        return $this->senderEmail;
    }

    public function setSenderEmail(?string $senderEmail): static
    {
        $this->senderEmail = $senderEmail;

        return $this;
    }

    public function getInstalledAt(): ?\DateTimeImmutable
    {
        return $this->installedAt;
    }

    public function isInstalled(): bool
    {
        return null !== $this->installedAt;
    }

    public function markAsInstalled(): static
    {
        $this->installedAt = new \DateTimeImmutable();

        return $this;
    }
}
