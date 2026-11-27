<?php

namespace App\Controller\Public;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    /**
     * Les pages de présentation sont désactivées par défaut : voir
     * PUBLIC_SHOWCASE_ENABLED dans .env. Les routes concernées portent une
     * `condition` de routage et répondent 404 tant que l'interrupteur est à 0.
     */
    private const SHOWCASE_CONDITION = "env('bool:PUBLIC_SHOWCASE_ENABLED')";

    public function __construct(
        #[Autowire(param: 'public_showcase_enabled')] private bool $showcaseEnabled,
    ) {}

    #[Route('/', name: 'app_home')]
    public function home(): Response
    {
        // Sans vitrine, l'accueil n'est qu'un aiguillage, comme dans la plupart
        // des applications auto-hébergées.
        if (!$this->showcaseEnabled) {
            return $this->redirectToRoute($this->getUser() ? 'app_dashboard' : 'app_login');
        }

        return $this->render('public/home/index.html.twig');
    }

    #[Route('/a-porpos', name: 'app_about', condition: self::SHOWCASE_CONDITION)]
    public function about(): Response
    {
        return $this->render('public/about.html.twig');
    }
}
