<?php

namespace App\Controller\Public;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LegalsController extends AbstractController
{
    #[Route('/legals', name: 'app_legals')]
    public function index(): Response
    {
        return $this->render('public/legals/legals.html.twig', [
            'controller_name' => 'LegalsController',
        ]);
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
