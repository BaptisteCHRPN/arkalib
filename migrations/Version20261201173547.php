<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201173547 extends AbstractMigration
{
    public function getDescription(): string
    {
        // Aucune ligne créée : une instance existante n'a rien publié tant que
        // son exploitant n'a pas rédigé ses mentions dans le back-office.
        return 'Mentions légales de l\'instance, rédigées en Markdown (une seule ligne)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE legal_notice (id INT NOT NULL, content LONGTEXT NOT NULL, created_at DATETIME DEFAULT NULL, updated_at DATETIME DEFAULT NULL, created_by_id INT DEFAULT NULL, updated_by_id INT DEFAULT NULL, INDEX IDX_A43B9FB9B03A8386 (created_by_id), INDEX IDX_A43B9FB9896DBBDE (updated_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE legal_notice ADD CONSTRAINT FK_A43B9FB9B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE legal_notice ADD CONSTRAINT FK_A43B9FB9896DBBDE FOREIGN KEY (updated_by_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE legal_notice DROP FOREIGN KEY FK_A43B9FB9B03A8386');
        $this->addSql('ALTER TABLE legal_notice DROP FOREIGN KEY FK_A43B9FB9896DBBDE');
        $this->addSql('DROP TABLE legal_notice');
    }
}
