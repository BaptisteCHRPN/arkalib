<?php

namespace App\Service\CompanyLookup;

use App\Model\CompanyIdentity;

/**
 * Retrouve l'identité d'une structure dans le répertoire Sirene.
 *
 * Le contrat ne dit pas d'où viennent les données : l'application dépend
 * de cette interface, jamais d'une API précise. En production, c'est
 * RechercheEntreprisesLookup ; dans les tests fonctionnels, un faux qui
 * répond sans réseau.
 *
 * Trois issues possibles, et seulement trois :
 *  - un CompanyIdentity : trouvé ;
 *  - null : la source a bien répondu, mais ne connaît pas ce numéro ;
 *  - CompanyLookupUnavailableException : la source n'a pas pu répondre.
 */
interface CompanyLookupInterface
{
    /**
     * L'adresse renvoyée est celle du siège social.
     *
     * @param string $siren 9 chiffres, déjà normalisé et validé par
     *                      SirenSiretFormat : vérifier la saisie est le
     *                      travail de l'appelant
     *
     * @throws CompanyLookupUnavailableException
     */
    public function findBySiren(string $siren): ?CompanyIdentity;

    /**
     * L'adresse renvoyée est celle de cet établissement, qui n'est pas
     * forcément le siège : voir CompanyIdentity::$isHeadOffice.
     *
     * @param string $siret 14 chiffres, déjà normalisé et validé par
     *                      SirenSiretFormat
     *
     * @throws CompanyLookupUnavailableException
     */
    public function findBySiret(string $siret): ?CompanyIdentity;
}
