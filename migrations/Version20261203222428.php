<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203222428 extends AbstractMigration
{
    public function getDescription(): string
    {
        // Colonnes toutes nullables : les organisations existantes restent
        // valides sans rien saisir. Aucun index unique, deux organisations
        // pouvant déclarer le même numéro.
        return 'Fiche d\'identité des organisations : SIREN, SIRET, RNA, sigle, adresse, catégorie juridique';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization ADD siren VARCHAR(9) DEFAULT NULL, ADD siret VARCHAR(14) DEFAULT NULL, ADD rna VARCHAR(10) DEFAULT NULL, ADD acronym VARCHAR(100) DEFAULT NULL, ADD address VARCHAR(255) DEFAULT NULL, ADD address_complement VARCHAR(255) DEFAULT NULL, ADD postal_code VARCHAR(10) DEFAULT NULL, ADD city VARCHAR(100) DEFAULT NULL, ADD legal_category_code VARCHAR(4) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE organization DROP siren, DROP siret, DROP rna, DROP acronym, DROP address, DROP address_complement, DROP postal_code, DROP city, DROP legal_category_code');
    }
}
