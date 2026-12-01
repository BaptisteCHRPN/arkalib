<?php

namespace App\Controller\Public;

use App\Service\LegalNoticeProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LegalsController extends AbstractController
{
    /**
     * Les mentions rédigées par l'exploitant dans le back-office. Rien de
     * rédigé : 404, et les pieds de page n'affichent pas le lien.
     */
    #[Route('/mentions-legales', name: 'app_legals', methods: ['GET'])]
    public function index(LegalNoticeProvider $legalNotice): Response
    {
        if (!$legalNotice->isPublished()) {
            throw $this->createNotFoundException('Aucune mention légale n\'a été rédigée.');
        }

        return $this->render('public/legals/legals.html.twig', [
            'notice' => $legalNotice->notice(),
        ]);
    }

    /** L'ancienne adresse, peut-être notée ou indexée ailleurs. */
    #[Route('/legals', name: 'app_legals_legacy', methods: ['GET'])]
    public function legacy(): Response
    {
        return $this->redirectToRoute('app_legals', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    // Les CGU d'un service que l'auteur n'exploite pas n'engagent personne :
    // désactivées par défaut avec la vitrine (PUBLIC_SHOWCASE_ENABLED dans .env),
    // de même que la case « J'accepte » de l'inscription.
    #[Route('/cgu', name: 'app_cgu', condition: "env('bool:PUBLIC_SHOWCASE_ENABLED')")]
    public function cgu(): Response
    {
        return $this->render('public/legals/cgu.html.twig', [
            'controller_name' => 'CguController',
        ]);
    }

    // Rien n'est vendu sur une instance auto-hébergée : désactivée par défaut
    // avec les autres pages de présentation (PUBLIC_SHOWCASE_ENABLED dans .env).
    #[Route('/cgv', name: 'app_cgv', condition: "env('bool:PUBLIC_SHOWCASE_ENABLED')")]
    public function cgv(): Response
    {
        return $this->render('public/legals/cgv.html.twig', [
            'controller_name' => 'CgvController',
        ]);
    }
}
