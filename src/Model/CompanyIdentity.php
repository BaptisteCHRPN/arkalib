<?php

namespace App\Model;

/**
 * Identité d'une structure telle que le répertoire Sirene la décrit, une
 * fois la réponse de l'API décodée et nettoyée : plus de JSON, plus de
 * « [ND] » (devenu null), une adresse déjà reconstituée.
 *
 * Produite par un CompanyLookupInterface, lue par la route de recherche
 * pour pré-remplir le formulaire. Ce n'est pas l'organisation : rien n'est
 * enregistré tant que l'utilisateur n'a pas validé le formulaire.
 */
final readonly class CompanyIdentity
{
    public function __construct(
        /** 9 chiffres : toujours connu, c'est lui qu'on a vérifié dans la réponse. */
        public string $siren,

        /** Dénomination (nom_raison_sociale). */
        public ?string $name,

        public ?string $acronym,

        /**
         * null pour une recherche par SIREN : l'adresse est celle du siège.
         * Sinon, le SIRET saisi, dont l'adresse est celle de l'établissement.
         */
        public ?string $siret,

        /** Numéro RNA, pour une association inscrite au répertoire. */
        public ?string $rna,

        /** Catégorie juridique Insee sur 4 chiffres ; 92xx pour une association. */
        public ?string $legalCategoryCode,

        /** Numéro et voie, sur une ligne. */
        public ?string $address,

        /** Toujours null pour un établissement : l'API ne le détaille pas. */
        public ?string $addressComplement,

        public ?string $postalCode,

        public ?string $city,

        /** L'adresse est-elle celle du siège social ? */
        public bool $isHeadOffice,

        /** La structure est-elle active (A) ou cessée (C) ? */
        public bool $active,

        /** L'établissement de l'adresse est-il ouvert (A) ou fermé (F) ? */
        public bool $establishmentActive,
    ) {
    }
}
