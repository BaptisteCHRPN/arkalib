<?php

namespace App\Tests;

use App\Entity\LegalNotice;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Publie des mentions légales le temps d'un test (aucune n'est semée :
 * une instance neuve n'en a pas). Annulé à la fin du test par DAMA.
 *
 * À utiliser dans une classe qui hérite de KernelTestCase ou de WebTestCase.
 */
trait LegalNoticeTrait
{
    protected function publishLegalNotice(string $content = "## Éditeur\n\nAssociation Les Lilas"): LegalNotice
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $notice = (new LegalNotice())->setContent($content);
        $entityManager->persist($notice);
        $entityManager->flush();

        return $notice;
    }
}
