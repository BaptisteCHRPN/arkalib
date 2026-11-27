<?php

namespace App\Controller\Backoffice;

use App\Form\InstanceSettingsType;
use App\Service\InstanceSettingsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Paramètres de l'instance » : les choix de l'exploitant, modifiables après
 * l'installation. Le technique (base, serveur d'e-mails) reste dans .env.local
 * et n'est jamais écrit depuis une page web.
 */
final class AdminSettingsController extends AbstractController
{
    #[Route('/admin/parametres', name: 'app_admin_settings', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        InstanceSettingsProvider $provider,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $settings = $provider->settings();
        $form = $this->createForm(InstanceSettingsType::class, $settings);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Sans effet si la ligne existe déjà ; sinon, c'est le premier
            // enregistrement qui la crée.
            $entityManager->persist($settings);
            $entityManager->flush();

            $this->addFlash('success', 'Les paramètres ont été enregistrés.');

            return $this->redirectToRoute('app_admin_settings', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/settings/edit.html.twig', [
            'settings' => $settings,
            'form' => $form,
        ]);
    }
}
