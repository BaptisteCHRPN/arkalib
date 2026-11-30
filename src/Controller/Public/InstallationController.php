<?php

namespace App\Controller\Public;

use App\Form\InstallationTokenType;
use App\Service\InstallationRequirements;
use App\Service\InstallationToken;
use App\Service\InstanceSettingsProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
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
 *
 * Le jeton saisi est gardé en session et revérifié à chaque écran : relancer
 * `arkalib:install` ou terminer l'installation l'invalide aussitôt.
 */
#[Route('/installation')]
final class InstallationController extends AbstractController
{
    private const SESSION_TOKEN = 'installation_token';

    public function __construct(
        private InstanceSettingsProvider $instance,
        private InstallationToken $token,
    ) {}

    #[Route('', name: 'app_installation', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $this->denyOnceInstalled();

        if ($this->isUnlocked($request)) {
            return $this->redirectToRoute('app_installation_requirements');
        }

        // Pas encore de jeton : seule la commande sur le serveur en donne un.
        if (!$this->token->exists()) {
            return $this->render('installation/index.html.twig', ['form' => null]);
        }

        $form = $this->createForm(InstallationTokenType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $value = trim((string) $form->get('token')->getData());

            if ($this->token->isValid($value)) {
                $request->getSession()->set(self::SESSION_TOKEN, $value);

                return $this->redirectToRoute('app_installation_requirements');
            }

            $form->get('token')->addError(new FormError(
                'Ce jeton ne correspond pas. Vérifiez-le, ou relancez la commande pour en obtenir un nouveau.'
            ));
        }

        return $this->render('installation/index.html.twig', ['form' => $form]);
    }

    /**
     * Écran 1 : affichage seul. « Continuer » n'apparaît que si tout est vert :
     * sans base joignable ni migrations, les écrans suivants ne pourraient
     * rien enregistrer.
     */
    #[Route('/prerequis', name: 'app_installation_requirements', methods: ['GET'])]
    public function requirements(Request $request, InstallationRequirements $requirements): Response
    {
        $this->denyOnceInstalled();
        if (!$this->isUnlocked($request)) {
            return $this->redirectToRoute('app_installation');
        }

        $checks = $requirements->check();

        return $this->render('installation/requirements.html.twig', [
            'checks' => $checks,
            'allPassed' => $requirements->allPassed($checks),
        ]);
    }

    #[Route('/identite', name: 'app_installation_identity', methods: ['GET'])]
    public function identity(Request $request): Response
    {
        $this->denyOnceInstalled();
        if (!$this->isUnlocked($request)) {
            return $this->redirectToRoute('app_installation');
        }

        return $this->render('installation/identity.html.twig');
    }

    private function isUnlocked(Request $request): bool
    {
        return $this->token->isValid((string) $request->getSession()->get(self::SESSION_TOKEN, ''));
    }

    private function denyOnceInstalled(): void
    {
        if ($this->instance->settings()->isInstalled()) {
            throw $this->createNotFoundException('Arkalib est déjà installé.');
        }
    }
}
