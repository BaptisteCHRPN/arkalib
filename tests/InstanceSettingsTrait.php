<?php

namespace App\Tests;

use App\Entity\InstanceSettings;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Accès, depuis un test, à la ligne de réglages semée dans tests/bootstrap.php.
 *
 * Elle existe déjà (instance installée, valeurs par défaut) : un test ne la
 * crée pas, il la modifie. Ses modifications sont annulées à la fin du test,
 * avec la transaction que DAMA ouvre autour de chacun.
 *
 * À utiliser dans une classe qui hérite de KernelTestCase ou de WebTestCase.
 */
trait InstanceSettingsTrait
{
    /** La ligne semée, prête à être modifiée puis enregistrée par flush(). */
    protected function instanceSettings(): InstanceSettings
    {
        return static::getContainer()->get(EntityManagerInterface::class)
            ->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID);
    }

    /** Enregistre les modifications faites sur instanceSettings(). */
    protected function saveInstanceSettings(): void
    {
        static::getContainer()->get(EntityManagerInterface::class)->flush();
    }

    /**
     * Supprime la ligne, le temps du test : pour vérifier ce qui se passe
     * sur une instance pas encore installée.
     */
    protected function removeInstanceSettings(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->remove($this->instanceSettings());
        $entityManager->flush();
    }
}
