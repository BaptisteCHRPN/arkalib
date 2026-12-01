<?php

namespace App\Entity;

use App\Entity\Trait\TraceableTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * Les mentions légales de l'instance, rédigées par son exploitant en Markdown.
 *
 * À part d'InstanceSettings, pour deux raisons : changer un réglage ne doit pas
 * modifier la date « Dernière mise à jour » des mentions, et ce long texte n'a
 * pas à être chargé à chaque page avec les réglages.
 *
 * Une seule ligne, à l'identifiant fixé, comme InstanceSettings. Pas de ligne,
 * ou un texte vide : rien n'est publié, /mentions-legales répond 404.
 */
#[ORM\Entity]
#[ORM\Table(name: 'legal_notice')]
class LegalNotice
{
    use TraceableTrait;

    public const SINGLETON_ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    private int $id = self::SINGLETON_ID;

    #[ORM\Column(type: 'text')]
    private string $content = '';

    public function getId(): int
    {
        return $this->id;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /** Null (champ vidé dans le formulaire) se lit comme un texte vide. */
    public function setContent(?string $content): static
    {
        $this->content = trim((string) $content);

        return $this;
    }

    public function isPublished(): bool
    {
        return '' !== $this->content;
    }
}
