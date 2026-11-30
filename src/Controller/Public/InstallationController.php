<?php

namespace App\Controller\Public;

use App\Form\InstallationAdminType;
use App\Form\InstallationTokenType;
use App\Form\InstanceSettingsType;
use App\Repository\UserRepository;
use App\Service\AccountCreator;
use App\Service\InstallationRequirements;
use App\Service\InstallationToken;
use App\Service\InstanceSettingsProvider;
use App\Service\TestEmailSender;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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
        private EntityManagerInterface $entityManager,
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
        if ($blocked = $this->blocked($request)) {
            return $blocked;
        }

        $checks = $requirements->check();

        return $this->render('installation/requirements.html.twig', [
            'checks' => $checks,
            'allPassed' => $requirements->allPassed($checks),
        ]);
    }

    /** Écran 2 : slogan et e-mail de contact. */
    #[Route('/identite', name: 'app_installation_identity', methods: ['GET', 'POST'])]
    public function identity(Request $request): Response
    {
        return $this->settingsScreen(
            $request,
            InstanceSettingsType::SECTION_IDENTITY,
            'installation/identity.html.twig',
            'app_installation_admin',
        );
    }

    /**
     * Écran 3 : le premier administrateur, vérifié d'office. S'il en existe
     * déjà un (retour en arrière, ou compte créé par app:create-user), l'écran
     * le montre au lieu d'en créer un second.
     */
    #[Route('/administrateur', name: 'app_installation_admin', methods: ['GET', 'POST'])]
    public function admin(Request $request, UserRepository $users, AccountCreator $accountCreator): Response
    {
        if ($blocked = $this->blocked($request)) {
            return $blocked;
        }

        if ($existing = $users->findOneInstanceAdmin()) {
            return $this->render('installation/admin.html.twig', ['admin' => $existing, 'form' => null]);
        }

        $form = $this->createForm(InstallationAdminType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $accountCreator->create(
                    $form->get('email')->getData(),
                    $form->get('plainPassword')->getData(),
                    trim($form->get('firstname')->getData()),
                    verified: true,
                    roles: ['ROLE_ADMIN'],
                );

                return $this->redirectToRoute('app_installation_access');
            } catch (\InvalidArgumentException|\DomainException $exception) {
                $form->get('email')->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('installation/admin.html.twig', ['admin' => null, 'form' => $form]);
    }

    /** Écran 4 : inscriptions, vérification d'e-mail, création d'organisations. */
    #[Route('/acces', name: 'app_installation_access', methods: ['GET', 'POST'])]
    public function access(Request $request): Response
    {
        return $this->settingsScreen(
            $request,
            InstanceSettingsType::SECTION_ACCESS,
            'installation/access.html.twig',
            'app_installation_emails',
        );
    }

    /**
     * Écran 5 : l'expéditeur des e-mails. « Envoyer un e-mail de test »
     * enregistre d'abord ce qui est saisi, pour que le test parte avec, puis
     * l'envoie à l'administrateur créé à l'écran 3 et revient sur l'écran.
     */
    #[Route('/emails', name: 'app_installation_emails', methods: ['GET', 'POST'])]
    public function emails(Request $request, UserRepository $users, TestEmailSender $testEmail): Response
    {
        $admin = $users->findOneInstanceAdmin();

        return $this->settingsScreen(
            $request,
            InstanceSettingsType::SECTION_EMAILS,
            'installation/emails.html.twig',
            'app_installation_summary',
            ['admin' => $admin],
            function () use ($request, $admin, $testEmail): ?Response {
                if ('test' !== $request->request->get('action') || null === $admin) {
                    return null;
                }

                try {
                    $testEmail->sendTo($admin->getEmail());
                    $this->addFlash('success', sprintf('E-mail de test envoyé à %s. Vérifiez qu\'il est bien arrivé, y compris dans les indésirables.', $admin->getEmail()));
                } catch (\Throwable $exception) {
                    $this->addFlash('error', sprintf('L\'e-mail de test n\'est pas parti : %s Vérifiez MAILER_DSN dans le fichier .env.local du serveur.', $exception->getMessage()));
                }

                return $this->redirectToRoute('app_installation_emails');
            },
        );
    }

    /**
     * Récapitulatif, puis verrouillage : l'instance est marquée installée, le
     * jeton détruit, et l'assistant répond 404 dès la requête suivante.
     *
     * Sans administrateur, pas de verrouillage : l'instance serait fermée à
     * tout le monde, assistant compris.
     */
    #[Route('/recapitulatif', name: 'app_installation_summary', methods: ['GET', 'POST'])]
    public function summary(Request $request, UserRepository $users): Response
    {
        if ($blocked = $this->blocked($request)) {
            return $blocked;
        }

        $admin = $users->findOneInstanceAdmin();

        if ($request->isMethod('POST')) {
            // Pas createAccessDeniedException() : pour un visiteur non connecté,
            // le pare-feu la changerait en redirection vers /login.
            if (!$this->isCsrfTokenValid('installation_finish', (string) $request->request->get('_token'))) {
                throw new AccessDeniedHttpException('Jeton CSRF invalide.');
            }

            if (null !== $admin) {
                $settings = $this->instance->settings()->markAsInstalled();
                $this->entityManager->persist($settings);
                $this->entityManager->flush();

                $this->token->destroy();
                $request->getSession()->remove(self::SESSION_TOKEN);

                $this->addFlash('success', 'Installation terminée. Connectez-vous avec le compte administrateur.');

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('installation/summary.html.twig', [
            'settings' => $this->instance->settings(),
            'admin' => $admin,
        ]);
    }

    /**
     * Un écran de réglages : une section d'InstanceSettingsType, enregistrée
     * dans la ligne de réglages. Le premier écran enregistré la crée ;
     * installedAt reste vide, si bien que le verrou tient jusqu'au bout.
     *
     * @param array<string, mixed>          $viewParameters variables de plus pour le template
     * @param (\Closure(): ?Response)|null $afterSave      une fois enregistré : sa réponse, ou null pour passer à l'écran suivant
     */
    private function settingsScreen(
        Request $request,
        string $section,
        string $template,
        string $nextRoute,
        array $viewParameters = [],
        ?\Closure $afterSave = null,
    ): Response {
        if ($blocked = $this->blocked($request)) {
            return $blocked;
        }

        $settings = $this->instance->settings();
        $form = $this->createForm(InstanceSettingsType::class, $settings, ['section' => $section]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($settings);
            $this->entityManager->flush();

            return ($afterSave ? $afterSave() : null) ?? $this->redirectToRoute($nextRoute);
        }

        return $this->render($template, ['form' => $form] + $viewParameters);
    }

    /**
     * Ce qui vaut pour tout écran après celui du jeton : 404 une fois
     * l'instance installée, retour au jeton tant qu'il n'a pas été saisi.
     */
    private function blocked(Request $request): ?Response
    {
        $this->denyOnceInstalled();

        return $this->isUnlocked($request) ? null : $this->redirectToRoute('app_installation');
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
