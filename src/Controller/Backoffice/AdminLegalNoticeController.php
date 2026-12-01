<?php

namespace App\Controller\Backoffice;

use App\Entity\LegalNotice;
use App\Form\LegalNoticeType;
use App\Service\InstanceSettingsProvider;
use App\Service\LegalNoticeProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Rédaction des mentions légales. Tant que rien n'a été enregistré, le
 * formulaire part d'un modèle à compléter ; la page publique n'existe qu'une
 * fois un texte enregistré.
 */
final class AdminLegalNoticeController extends AbstractController
{
    #[Route('/admin/mentions-legales', name: 'app_admin_legal_notice', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        LegalNoticeProvider $provider,
        InstanceSettingsProvider $instance,
        EntityManagerInterface $entityManager,
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $notice = $provider->notice();
        $isDraft = null === $notice;

        if ($isDraft) {
            $notice = (new LegalNotice())->setContent($this->renderView('admin/legal_notice/_model.md.twig', [
                'contactEmail' => $instance->settings()->getContactEmail(),
            ]));
        }

        $form = $this->createForm(LegalNoticeType::class, $notice);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($notice);
            $entityManager->flush();

            $this->addFlash('success', $notice->isPublished()
                ? 'Les mentions légales ont été enregistrées et sont publiées.'
                : 'Le texte est vide : les mentions légales ne sont plus publiées.');

            return $this->redirectToRoute('app_admin_legal_notice', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/legal_notice/edit.html.twig', [
            'notice' => $notice,
            'isDraft' => $isDraft,
            'form' => $form,
        ]);
    }
}
