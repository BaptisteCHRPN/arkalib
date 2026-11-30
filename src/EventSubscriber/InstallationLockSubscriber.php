<?php

namespace App\EventSubscriber;

use App\Service\InstanceSettingsProvider;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tant que l'instance n'est pas installée, toute page renvoie vers l'assistant.
 *
 * « Installée » : la ligne de réglages existe et installedAt est renseigné
 * (InstanceSettings::isInstalled). Une base injoignable ou sans migrations
 * se lit comme « pas installée » (voir InstanceSettingsProvider) : l'assistant
 * s'affiche et le dira.
 *
 * Priorité 16 : après le routeur (32), qui fournit `_route`, et avant le
 * pare-feu (8) : inutile d'authentifier qui que ce soit sur une instance
 * qui n'a pas encore de comptes.
 */
final class InstallationLockSubscriber implements EventSubscriberInterface
{
    /** Les routes de l'assistant commencent toutes par ce préfixe. */
    public const WIZARD_ROUTE_PREFIX = 'app_installation';

    public function __construct(
        private InstanceSettingsProvider $instance,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 16],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        // Une sous-requête (page d'erreur, `render()` dans un template) ne
        // mène l'utilisateur nulle part.
        if (!$event->isMainRequest()) {
            return;
        }

        $route = $event->getRequest()->attributes->get('_route');

        // Sans route, c'est une 404 : la laisser s'afficher. Les routes
        // internes (profileur, barre de débogage) commencent par un souligné.
        if (null === $route || str_starts_with($route, '_') || str_starts_with($route, self::WIZARD_ROUTE_PREFIX)) {
            return;
        }

        if ($this->instance->settings()->isInstalled()) {
            return;
        }

        $event->setResponse(new RedirectResponse($this->urlGenerator->generate('app_installation')));
    }
}
