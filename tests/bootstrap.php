<?php

use App\Entity\InstanceSettings;
use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}

/*
 * Une instance installée, semée une fois pour toute la suite.
 *
 * Sans elle, le verrou d'installation renverrait chaque page vers
 * /installation. Elle est écrite ici, avant que DAMA n'ouvre la transaction
 * de chaque test : elle est donc réellement enregistrée, et ce qu'un test y
 * change est annulé à la fin du test comme le reste.
 *
 * Effacée puis recréée à chaque lancement : la base SQLite locale survit
 * d'une exécution à l'autre, et la ligne doit toujours partir des valeurs
 * par défaut de l'entité.
 */
(static function (): void {
    $kernel = new Kernel('test', (bool) $_SERVER['APP_DEBUG']);
    $kernel->boot();

    /** @var EntityManagerInterface $entityManager */
    $entityManager = $kernel->getContainer()->get('doctrine')->getManager();
    $entityManager->createQuery('DELETE FROM '.InstanceSettings::class)->execute();
    $entityManager->persist((new InstanceSettings())->markAsInstalled());
    $entityManager->flush();

    $kernel->shutdown();
})();
