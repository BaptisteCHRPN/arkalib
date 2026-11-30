<?php

namespace App\Controller\Backoffice;

use App\Entity\User;
use App\Service\InstallationRequirements;
use App\Service\InstanceSettingsProvider;
use App\Service\TestEmailSender;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « État de l'instance » : ce que l'assistant vérifiait à l'installation,
 * relu à la demande, et l'e-mail de test, que l'exploitant peut renvoyer
 * quand il change de serveur d'e-mails.
 *
 * Rien ici ne modifie la configuration : on constate, on n'écrit pas
 * .env.local.
 */
final class AdminStatusController extends AbstractController
{
    #[Route('/admin/etat', name: 'app_admin_status', methods: ['GET'])]
    public function index(InstallationRequirements $requirements, InstanceSettingsProvider $instance): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $checks = $requirements->check();

        return $this->render('admin/status/index.html.twig', [
            'checks' => $checks,
            'allPassed' => $requirements->allPassed($checks),
            'settings' => $instance->settings(),
        ]);
    }

    /** L'e-mail part vers l'administrateur qui clique : il peut vérifier sa boîte. */
    #[Route('/admin/etat/email-de-test', name: 'app_admin_status_test_email', methods: ['POST'])]
    public function sendTestEmail(Request $request, TestEmailSender $testEmail): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        if (!$this->isCsrfTokenValid('admin_test_email', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'La demande a expiré. Réessayez.');

            return $this->redirectToRoute('app_admin_status', [], Response::HTTP_SEE_OTHER);
        }

        /** @var User $admin */
        $admin = $this->getUser();

        try {
            $testEmail->sendTo($admin->getEmail());
            $this->addFlash('success', sprintf('E-mail de test envoyé à %s. Vérifiez qu\'il est bien arrivé, y compris dans les indésirables.', $admin->getEmail()));
        } catch (\Throwable $exception) {
            $this->addFlash('error', sprintf('L\'e-mail de test n\'est pas parti : %s Vérifiez MAILER_DSN dans le fichier .env.local du serveur.', $exception->getMessage()));
        }

        return $this->redirectToRoute('app_admin_status', [], Response::HTTP_SEE_OTHER);
    }
}
