<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130185606 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paramètres de l\'instance : date du dernier e-mail de test (null : jamais envoyé)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instance_settings ADD test_email_sent_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instance_settings DROP test_email_sent_at');
    }
}
