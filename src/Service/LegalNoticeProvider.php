<?php

namespace App\Service;

use App\Entity\LegalNotice;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Le point d'entrée unique pour lire les mentions légales.
 *
 * Exposé à Twig sous le nom `legal_notice` : les pieds de page n'affichent le
 * lien que si `legal_notice.published`. Lu une fois par requête, au premier
 * appel ; reset() est appelé par Symfony entre deux requêtes.
 */
final class LegalNoticeProvider implements ResetInterface
{
    private bool $loaded = false;
    private ?LegalNotice $notice = null;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}

    /** La ligne enregistrée, ou null s'il n'y en a pas. */
    public function notice(): ?LegalNotice
    {
        if (!$this->loaded) {
            $this->notice = $this->load();
            $this->loaded = true;
        }

        return $this->notice;
    }

    public function isPublished(): bool
    {
        return $this->notice()?->isPublished() ?? false;
    }

    public function reset(): void
    {
        $this->loaded = false;
        $this->notice = null;
    }

    private function load(): ?LegalNotice
    {
        try {
            return $this->entityManager->find(LegalNotice::class, LegalNotice::SINGLETON_ID);
        } catch (DbalException $exception) {
            // Base injoignable ou migrations pas encore appliquées : un pied de
            // page sans lien vaut mieux qu'une page en erreur.
            $this->logger->warning('Mentions légales illisibles, considérées comme non publiées.', [
                'exception' => $exception,
            ]);

            return null;
        }
    }
}
