<?php

namespace App\Service;

use App\Entity\InstanceSettings;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Le point d'entrée unique pour lire les paramètres de l'instance.
 *
 * Renvoie toujours un objet : la ligne enregistrée si elle existe, sinon une
 * instance neuve aux valeurs par défaut, qui n'est pas enregistrée pour autant.
 * Ainsi personne n'a à se demander « et si la ligne manque ? ».
 *
 * Exposé à Twig sous le nom `instance` : `{{ instance.settings.tagline }}`.
 * La lecture n'a lieu qu'au premier appel, une fois par requête. reset() est
 * appelé par Symfony entre deux requêtes d'un même processus.
 */
final class InstanceSettingsProvider implements ResetInterface
{
    private ?InstanceSettings $settings = null;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
    ) {}

    public function settings(): InstanceSettings
    {
        return $this->settings ??= $this->load();
    }

    public function reset(): void
    {
        $this->settings = null;
    }

    private function load(): InstanceSettings
    {
        try {
            return $this->entityManager->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID)
                ?? new InstanceSettings();
        } catch (DbalException $exception) {
            // Base injoignable ou migrations pas encore appliquées : l'assistant
            // d'installation doit pouvoir s'afficher pour le signaler.
            $this->logger->warning('Paramètres de l\'instance illisibles, valeurs par défaut utilisées.', [
                'exception' => $exception,
            ]);

            return new InstanceSettings();
        }
    }
}
