<?php

namespace App\Tests\Double;

use App\Model\CompanyIdentity;
use App\Service\CompanyLookup\CompanyLookupInterface;
use App\Service\CompanyLookup\CompanyLookupUnavailableException;

/**
 * Remplace l'API dans les tests fonctionnels (voir le bloc when@test de
 * config/services.yaml) : réponses instantanées, sans réseau, toujours les
 * mêmes.
 *
 * Un petit annuaire fixe, plus un numéro qui simule une panne. Tout autre
 * numéro est inconnu. Les numéros sont réels et respectent la clé de
 * Luhn : la route les laisse donc passer jusqu'ici.
 */
final class FakeCompanyLookup implements CompanyLookupInterface
{
    /** Une association : siège, RNA, aucun avertissement. */
    public const ASSOCIATION_SIREN = '339863417';

    /** Une société : avertissement « n'est pas une association ». */
    public const COMPANY_SIREN = '552032534';

    /** Établissement secondaire fermé d'une société. */
    public const CLOSED_ESTABLISHMENT_SIRET = '47941722200029';

    /** Valide pour la clé de Luhn, mais provoque une panne simulée. */
    public const UNAVAILABLE_SIREN = '999999998';

    /**
     * Les numéros reçus, dans l'ordre : un test peut ainsi vérifier que la
     * route n'a pas appelé la source (saisie invalide, par exemple).
     *
     * @var list<string>
     */
    public array $calls = [];

    public function findBySiren(string $siren): ?CompanyIdentity
    {
        $this->calls[] = $siren;

        return match ($siren) {
            self::UNAVAILABLE_SIREN => throw new CompanyLookupUnavailableException('Panne simulée par FakeCompanyLookup.'),
            self::ASSOCIATION_SIREN => new CompanyIdentity(
                siren: self::ASSOCIATION_SIREN,
                name: 'LES RESTAURANTS DU COEUR',
                acronym: null,
                siret: null,
                rna: 'W751074179',
                legalCategoryCode: '9230',
                address: '42 RUE DE CLICHY',
                addressComplement: null,
                postalCode: '75009',
                city: 'PARIS',
                isHeadOffice: true,
                active: true,
                establishmentActive: true,
            ),
            self::COMPANY_SIREN => new CompanyIdentity(
                siren: self::COMPANY_SIREN,
                name: 'DANONE',
                acronym: null,
                siret: null,
                rna: null,
                legalCategoryCode: '5599',
                address: '59-61 RUE LA FAYETTE',
                addressComplement: null,
                postalCode: '75009',
                city: 'PARIS',
                isHeadOffice: true,
                active: true,
                establishmentActive: true,
            ),
            default => null,
        };
    }

    public function findBySiret(string $siret): ?CompanyIdentity
    {
        $this->calls[] = $siret;

        return match ($siret) {
            self::CLOSED_ESTABLISHMENT_SIRET => new CompanyIdentity(
                siren: '479417222',
                name: 'SARL BIAGOU DANON',
                acronym: 'SARL B D',
                siret: self::CLOSED_ESTABLISHMENT_SIRET,
                rna: null,
                legalCategoryCode: '5499',
                address: '44 RUE SALOMON REINACH',
                addressComplement: null,
                postalCode: '69007',
                city: 'LYON',
                isHeadOffice: false,
                active: true,
                establishmentActive: false,
            ),
            default => null,
        };
    }
}
