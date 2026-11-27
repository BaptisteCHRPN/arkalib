<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261127233508 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Paramètres de l\'instance ; une instance qui a déjà des comptes est marquée installée';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE instance_settings (id INT NOT NULL, name VARCHAR(100) NOT NULL, tagline VARCHAR(255) NOT NULL, contact_email VARCHAR(180) DEFAULT NULL, timezone VARCHAR(64) NOT NULL, registration_policy VARCHAR(20) NOT NULL, email_verification_required TINYINT NOT NULL, organization_creation_policy VARCHAR(20) NOT NULL, sender_name VARCHAR(100) DEFAULT NULL, sender_email VARCHAR(180) DEFAULT NULL, installed_at DATETIME DEFAULT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL, created_by_id INT DEFAULT NULL, updated_by_id INT DEFAULT NULL, INDEX IDX_E7EFA702B03A8386 (created_by_id), INDEX IDX_E7EFA702896DBBDE (updated_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE instance_settings ADD CONSTRAINT FK_E7EFA702B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE instance_settings ADD CONSTRAINT FK_E7EFA702896DBBDE FOREIGN KEY (updated_by_id) REFERENCES user (id)');

        // Une instance qui a déjà des comptes (la beta, la prod) fonctionne
        // depuis longtemps : sans cette ligne, le verrou d'installation la
        // renverrait vers l'assistant. Les valeurs sont les défauts de
        // l'entité, c'est-à-dire le comportement d'avant les réglages.
        // Une base vide, elle, reste sans ligne : c'est l'assistant qui la crée.
        $this->addSql(<<<'SQL'
            INSERT INTO instance_settings
                (id, name, tagline, timezone, registration_policy, email_verification_required,
                 organization_creation_policy, installed_at, created_at)
            SELECT 1, 'Arkalib', 'Les budgets de votre association, sans jargon comptable.', 'Europe/Paris',
                   'open', 1, 'everyone', NOW(), NOW()
            FROM DUAL
            WHERE EXISTS (SELECT 1 FROM `user`)
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE instance_settings DROP FOREIGN KEY FK_E7EFA702B03A8386');
        $this->addSql('ALTER TABLE instance_settings DROP FOREIGN KEY FK_E7EFA702896DBBDE');
        $this->addSql('DROP TABLE instance_settings');
    }
}
