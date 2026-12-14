<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        // Nullable : les budgets existants n'ont pas de solde de départ, et
        // « pas saisi » ne doit pas se confondre avec un solde à zéro.
        return 'Budget : solde du compte au début du budget';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE budget ADD opening_balance NUMERIC(12, 2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE budget DROP opening_balance');
    }
}
