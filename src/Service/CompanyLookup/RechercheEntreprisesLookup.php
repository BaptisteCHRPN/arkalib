<?php

namespace App\Service\CompanyLookup;

use App\Model\CompanyIdentity;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Interroge l'API publique Recherche d'entreprises (sans clé) :
 * https://recherche-entreprises.api.gouv.fr/docs/
 *
 * Tout ce qui concerne cette API précise (URL, paramètres, noms des champs
 * JSON, « [ND] ») reste dans cette classe : le reste de l'application ne
 * voit que des CompanyIdentity.
 */
final class RechercheEntreprisesLookup implements CompanyLookupInterface
{
    /**
     * Valeur renvoyée à la place d'une donnée non diffusible (une personne
     * physique qui s'est opposée à la diffusion de son adresse, par exemple).
     */
    private const NOT_DISCLOSED = '[ND]';

    public function __construct(
        // Client « scopé » : base_uri, en-têtes et délais sont réglés dans
        // config/packages/framework.yaml.
        #[Target('recherche_entreprises.client')]
        private readonly HttpClientInterface $client,
    ) {
    }

    public function findBySiren(string $siren): ?CompanyIdentity
    {
        $result = $this->search($siren, $siren, withEstablishments: false);

        if (null === $result) {
            return null;
        }

        $headOffice = self::block($result, 'siege');

        return $this->identity(
            $result,
            siret: null,
            address: self::headOfficeStreet($headOffice),
            addressComplement: self::text($headOffice, 'complement_adresse'),
            postalCode: self::text($headOffice, 'code_postal'),
            city: self::text($headOffice, 'libelle_commune'),
            isHeadOffice: true,
            establishmentActive: 'F' !== ($headOffice['etat_administratif'] ?? null),
        );
    }

    public function findBySiret(string $siret): ?CompanyIdentity
    {
        $result = $this->search($siret, substr($siret, 0, 9), withEstablishments: true);

        if (null === $result) {
            return null;
        }

        $establishment = self::matchingEstablishment($result, $siret);

        if (null === $establishment) {
            return null;
        }

        $headOffice = self::block($result, 'siege');

        // Le SIRET du siège : on préfère l'adresse détaillée du bloc
        // « siege », qui sépare le complément de la voie.
        if (($headOffice['siret'] ?? null) === $siret) {
            return $this->identity(
                $result,
                siret: $siret,
                address: self::headOfficeStreet($headOffice),
                addressComplement: self::text($headOffice, 'complement_adresse'),
                postalCode: self::text($headOffice, 'code_postal'),
                city: self::text($headOffice, 'libelle_commune'),
                isHeadOffice: true,
                establishmentActive: 'F' !== ($headOffice['etat_administratif'] ?? null),
            );
        }

        // Un établissement secondaire : l'API ne donne son adresse que sur
        // une ligne, sans complément séparé.
        $postalCode = self::text($establishment, 'code_postal');

        return $this->identity(
            $result,
            siret: $siret,
            address: self::streetFromOneLine(self::text($establishment, 'adresse'), $postalCode),
            addressComplement: null,
            postalCode: $postalCode,
            city: self::text($establishment, 'libelle_commune'),
            isHeadOffice: true === ($establishment['est_siege'] ?? false),
            establishmentActive: 'F' !== ($establishment['etat_administratif'] ?? null),
        );
    }

    /**
     * Envoie la requête et renvoie le premier résultat, ou null s'il n'y en
     * a pas ou si ce n'est pas la structure demandée.
     *
     * @return array<string, mixed>|null
     *
     * @throws CompanyLookupUnavailableException
     */
    private function search(string $number, string $expectedSiren, bool $withEstablishments): ?array
    {
        $include = 'siege,complements'.($withEstablishments ? ',matching_etablissements' : '');

        try {
            // request() n'attend pas la réponse : il prépare l'échange et
            // rend la main aussitôt.
            $response = $this->client->request('GET', '/search', [
                'query' => [
                    'q' => $number,
                    'minimal' => 'true',
                    'include' => $include,
                ],
            ]);

            // C'est ici qu'on attend vraiment le serveur. toArray() lève une
            // exception si le réseau échoue, si le code HTTP n'est pas 2xx
            // (429, 500…) ou si le corps n'est pas du JSON.
            $data = $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new CompanyLookupUnavailableException(sprintf('API Recherche d\'entreprises indisponible pour « %s » : %s', $number, $e->getMessage()), 0, $e);
        }

        // Numéro inconnu : l'API répond 200 avec une liste vide.
        $result = $data['results'][0] ?? null;

        // Défense en profondeur : q est une recherche plein texte, le premier
        // résultat pourrait être une autre structure. Comparaison stricte.
        if (!is_array($result) || ($result['siren'] ?? null) !== $expectedSiren) {
            return null;
        }

        return $result;
    }

    /**
     * Les champs communs à toutes les recherches (dénomination, état…),
     * complétés par l'adresse choisie par l'appelant.
     *
     * @param array<string, mixed> $result
     */
    private function identity(
        array $result,
        ?string $siret,
        ?string $address,
        ?string $addressComplement,
        ?string $postalCode,
        ?string $city,
        bool $isHeadOffice,
        bool $establishmentActive,
    ): CompanyIdentity {
        return new CompanyIdentity(
            siren: $result['siren'],
            name: self::text($result, 'nom_raison_sociale'),
            acronym: self::text($result, 'sigle'),
            siret: $siret,
            rna: self::text(self::block($result, 'complements'), 'identifiant_association'),
            legalCategoryCode: self::text($result, 'nature_juridique'),
            address: $address,
            addressComplement: $addressComplement,
            postalCode: $postalCode,
            city: $city,
            isHeadOffice: $isHeadOffice,
            active: 'C' !== ($result['etat_administratif'] ?? null),
            establishmentActive: $establishmentActive,
        );
    }

    /**
     * L'établissement dont le SIRET est exactement celui demandé.
     *
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>|null
     */
    private static function matchingEstablishment(array $result, string $siret): ?array
    {
        $establishments = $result['matching_etablissements'] ?? [];

        if (!is_array($establishments)) {
            return null;
        }

        foreach ($establishments as $establishment) {
            if (is_array($establishment) && ($establishment['siret'] ?? null) === $siret) {
                return $establishment;
            }
        }

        return null;
    }

    /**
     * Ligne de voie du siège, à partir des champs détaillés :
     * « 59-61 RUE LA FAYETTE », « 12 B AVENUE … ».
     *
     * @param array<string, mixed> $headOffice
     */
    private static function headOfficeStreet(array $headOffice): ?string
    {
        $number = self::text($headOffice, 'numero_voie');
        $lastNumber = self::text($headOffice, 'dernier_numero_voie');

        // Une plage de numéros : « 59-61 ».
        if (null !== $number && null !== $lastNumber && $lastNumber !== $number) {
            $number .= '-'.$lastNumber;
        }

        $parts = array_filter(
            [
                $number,
                self::text($headOffice, 'indice_repetition'),
                self::text($headOffice, 'type_voie'),
                self::text($headOffice, 'libelle_voie'),
            ],
            static fn (?string $part): bool => null !== $part,
        );

        return [] === $parts ? null : implode(' ', $parts);
    }

    /**
     * « 44 RUE SALOMON REINACH 69007 LYON » → « 44 RUE SALOMON REINACH » :
     * on coupe juste avant le code postal. Couper au code postal plutôt que
     * retirer « 69007 LYON » résiste à une mention CEDEX après la ville.
     */
    private static function streetFromOneLine(?string $line, ?string $postalCode): ?string
    {
        if (null === $line) {
            return null;
        }

        if (null !== $postalCode) {
            $position = strrpos($line, ' '.$postalCode);

            if (false !== $position) {
                $line = substr($line, 0, $position);
            }
        }

        $line = trim($line);

        return '' === $line ? null : $line;
    }

    /**
     * Un sous-objet du JSON (« siege », « complements »), ou un tableau vide
     * s'il manque : la suite n'a pas à tester sa présence.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function block(array $data, string $key): array
    {
        return is_array($data[$key] ?? null) ? $data[$key] : [];
    }

    /**
     * Une valeur texte nettoyée : null si absente, vide, non textuelle ou
     * non diffusible.
     *
     * @param array<string, mixed> $data
     */
    private static function text(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        return '' === $value || self::NOT_DISCLOSED === $value ? null : $value;
    }
}
