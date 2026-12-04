<?php

namespace App\Controller\Member;

use App\Model\CompanyIdentity;
use App\Service\CompanyLookup\CompanyLookupInterface;
use App\Service\CompanyLookup\CompanyLookupUnavailableException;
use App\Validator\SirenSiretFormat;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Recherche d'une structure par SIREN ou SIRET, pour pré-remplir le
 * formulaire d'une organisation. Appelée par le bouton « Rechercher » :
 * répond en JSON, n'enregistre rien.
 *
 * Pas de jeton CSRF : la route ne fait que lire (GET), et un site tiers qui
 * la déclencherait ne pourrait pas lire la réponse.
 */
final class CompanyLookupController extends AbstractController
{
    public function __construct(
        private readonly CompanyLookupInterface $lookup,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Connexion exigée : sans elle, n'importe qui pourrait se servir de
     * l'instance comme d'un relais vers l'API, et épuiser la limite
     * d'appels qu'elle partage entre tous ses utilisateurs.
     */
    #[IsGranted('ROLE_USER')]
    #[Route('/organisation/recherche-siren', name: 'app_member_company_lookup', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $number = SirenSiretFormat::normalize($request->query->getString('q'));

        $isSiren = SirenSiretFormat::isValidSiren($number);
        $isSiret = !$isSiren && SirenSiretFormat::isValidSiret($number);

        // 422 : la saisie elle-même est fautive, inutile d'appeler l'API.
        if (!$isSiren && !$isSiret) {
            return $this->error(Response::HTTP_UNPROCESSABLE_ENTITY, self::invalidInputMessage($number));
        }

        try {
            $identity = $isSiren
                ? $this->lookup->findBySiren($number)
                : $this->lookup->findBySiret($number);
        } catch (CompanyLookupUnavailableException $e) {
            // Le détail technique va dans les journaux, pas à l'écran. Niveau
            // error : en production, monolog (fingers_crossed) n'écrit rien
            // en dessous, et une panne de l'API passerait inaperçue.
            $this->logger->error('Recherche SIREN/SIRET impossible : {message}', [
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);

            return $this->error(
                Response::HTTP_SERVICE_UNAVAILABLE,
                'Le service de recherche est momentanément indisponible. Réessayez dans quelques instants, ou remplissez les champs vous-même.',
            );
        }

        if (null === $identity) {
            return $this->error(Response::HTTP_NOT_FOUND, $isSiren
                ? 'Aucune structure ne correspond à ce SIREN dans le répertoire Sirene. Vérifiez le numéro, ou remplissez les champs vous-même.'
                : 'Aucun établissement ne correspond à ce SIRET dans le répertoire Sirene. Vérifiez le numéro, ou remplissez les champs vous-même.');
        }

        return $this->json([
            // Les valeurs à reporter dans le formulaire, sous le nom de la
            // propriété d'Organization correspondante.
            'identity' => [
                'name' => $identity->name,
                'acronym' => $identity->acronym,
                'siren' => $identity->siren,
                'siret' => $identity->siret,
                'rna' => $identity->rna,
                'legalCategoryCode' => $identity->legalCategoryCode,
                'address' => $identity->address,
                'addressComplement' => $identity->addressComplement,
                'postalCode' => $identity->postalCode,
                'city' => $identity->city,
            ],
            'origin' => self::originMessage($identity),
            'warnings' => self::warnings($identity),
        ]);
    }

    private function error(int $status, string $message): JsonResponse
    {
        return $this->json(['error' => $message], $status);
    }

    private static function invalidInputMessage(string $number): string
    {
        // Le bon nombre de chiffres : c'est la clé de contrôle qui échoue.
        if (9 === strlen($number) || 14 === strlen($number)) {
            return 'Ce numéro n\'est pas valide : vérifiez qu\'il ne contient pas de faute de frappe.';
        }

        return 'Saisissez un SIREN (9 chiffres) ou un SIRET (14 chiffres).';
    }

    /**
     * D'où vient l'adresse : le siège, ou un établissement qui n'est pas le
     * siège, et qu'il faut alors signaler.
     */
    private static function originMessage(CompanyIdentity $identity): string
    {
        if ($identity->isHeadOffice) {
            return 'Adresse récupérée : siège social.';
        }

        return sprintf(
            'Adresse récupérée : établissement %s. Attention, ce n\'est pas le siège social de la structure.',
            self::formatSiret((string) $identity->siret),
        );
    }

    /**
     * Avertissements non bloquants : l'utilisateur reste libre d'enregistrer.
     *
     * @return list<string>
     */
    private static function warnings(CompanyIdentity $identity): array
    {
        $warnings = [];

        if (!$identity->active) {
            $warnings[] = 'Cette structure est déclarée cessée dans le répertoire Sirene.';
        }

        if (!$identity->establishmentActive) {
            $warnings[] = 'Cet établissement est déclaré fermé dans le répertoire Sirene.';
        }

        // Les catégories 92xx sont les associations (9220 : association
        // déclarée). Sans catégorie connue, on ne conclut rien.
        if (null !== $identity->legalCategoryCode && !str_starts_with($identity->legalCategoryCode, '92')) {
            $warnings[] = sprintf(
                'D\'après le répertoire Sirene, cette structure n\'est pas une association (catégorie juridique %s).',
                $identity->legalCategoryCode,
            );
        }

        return $warnings;
    }

    /** « 47941722200029 » → « 479 417 222 00029 », comme sur un avis Insee. */
    private static function formatSiret(string $siret): string
    {
        return sprintf('%s %s %s %s', substr($siret, 0, 3), substr($siret, 3, 3), substr($siret, 6, 3), substr($siret, 9));
    }
}
