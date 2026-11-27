<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ContactController extends AbstractController
{
    // Désactivée par défaut, comme les autres pages de présentation : voir
    // PUBLIC_SHOWCASE_ENABLED dans .env. Le formulaire n'a d'ailleurs jamais
    // été branché (il poste vers « # »).
    #[Route('/contact', name: 'app_contact', condition: "env('bool:PUBLIC_SHOWCASE_ENABLED')")]
    public function index(): Response
    {
        return $this->render('public/contact/contact.html.twig', [
            'controller_name' => 'ContactController',
        ]);
    }
}
