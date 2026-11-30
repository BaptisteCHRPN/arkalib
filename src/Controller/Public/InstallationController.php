<?php

namespace App\Controller\Public;

use App\Service\InstanceSettingsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * L'assistant d'installation, au premier lancement.
 *
 * Public, et sans JavaScript : base.html.twig n'a pas d'importmap. Une fois
 * l'instance installée, il n'existe plus (404).
 *
 * Toutes ses routes commencent par `app_installation` : c'est ce qui les
 * exempte du verrou (InstallationLockSubscriber).
 */
#[Route('/installation')]
final class InstallationController extends AbstractController
{
    public function __construct(
        private InstanceSettingsProvider $instance,
    ) {}

    #[Route('', name: 'app_installation', methods: ['GET'])]
    public function index(): Response
    {
        $this->denyOnceInstalled();

        return $this->render('installation/index.html.twig');
    }

    private function denyOnceInstalled(): void
    {
        if ($this->instance->settings()->isInstalled()) {
            throw $this->createNotFoundException('Arkalib est déjà installé.');
        }
    }
}
