<?php

namespace App\Service;

use App\Model\RequirementCheck;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Version\MigrationStatusCalculator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Ce que l'écran des prérequis de l'assistant vérifie, sans rien modifier.
 *
 * Aucune vérification ne doit planter : une base injoignable est justement
 * ce qu'il faut afficher. D'où les `catch (\Throwable)`.
 */
final class InstallationRequirements
{
    public const MINIMUM_PHP = '8.2.0';

    /** Exigées par composer.json, plus PDO pour la base. */
    private const EXTENSIONS = ['ctype', 'iconv', 'pdo'];

    public function __construct(
        private Connection $connection,
        // Paresseux (voir services.yaml) : n'est construit qu'à l'appel,
        // dans le `try`, si bien qu'une base injoignable ne fait rien planter.
        private MigrationStatusCalculator $migrations,
        #[Autowire('%kernel.project_dir%/var')] private string $varDirectory,
        private string $phpVersion = \PHP_VERSION,
    ) {}

    /** @return list<RequirementCheck> */
    public function check(): array
    {
        $database = $this->checkDatabase();

        return [
            $this->checkPhp(),
            $this->checkExtensions(),
            $this->checkVarDirectory(),
            $database,
            $this->checkMigrations($database->passed),
        ];
    }

    /** @param list<RequirementCheck> $checks */
    public function allPassed(array $checks): bool
    {
        foreach ($checks as $check) {
            if (!$check->passed) {
                return false;
            }
        }

        return true;
    }

    private function checkPhp(): RequirementCheck
    {
        $passed = version_compare($this->phpVersion, self::MINIMUM_PHP, '>=');

        return new RequirementCheck(
            sprintf('PHP %s ou plus', rtrim(self::MINIMUM_PHP, '.0')),
            $passed,
            $passed ? '' : sprintf('Version installée : %s. Mettez PHP à jour.', $this->phpVersion),
        );
    }

    private function checkExtensions(): RequirementCheck
    {
        $required = self::EXTENSIONS;
        // Le pilote vient de DATABASE_URL : pdo_mysql, pdo_pgsql, pdo_sqlite…
        $driver = $this->connection->getParams()['driver'] ?? null;
        if (\is_string($driver) && str_starts_with($driver, 'pdo_')) {
            $required[] = $driver;
        }

        $missing = array_values(array_filter($required, static fn (string $extension) => !\extension_loaded($extension)));

        return new RequirementCheck(
            sprintf('Extensions PHP : %s', implode(', ', $required)),
            [] === $missing,
            [] === $missing ? '' : sprintf('Manquantes : %s. Activez-les dans la configuration de PHP (php.ini).', implode(', ', $missing)),
        );
    }

    private function checkVarDirectory(): RequirementCheck
    {
        $passed = is_dir($this->varDirectory) && is_writable($this->varDirectory);

        return new RequirementCheck(
            'Dossier var/ accessible en écriture',
            $passed,
            $passed ? '' : sprintf('Le serveur web doit pouvoir écrire dans %s.', $this->varDirectory),
        );
    }

    private function checkDatabase(): RequirementCheck
    {
        try {
            $this->connection->fetchOne('SELECT 1');

            return new RequirementCheck('Base de données joignable', true);
        } catch (\Throwable $exception) {
            return new RequirementCheck(
                'Base de données joignable',
                false,
                sprintf('Vérifiez DATABASE_URL dans le fichier .env.local du serveur. Erreur : %s', $exception->getMessage()),
            );
        }
    }

    private function checkMigrations(bool $databaseReachable): RequirementCheck
    {
        $label = 'Migrations de la base appliquées';

        if (!$databaseReachable) {
            return new RequirementCheck($label, false, 'Impossible à vérifier tant que la base de données n\'est pas joignable.');
        }

        try {
            $pending = \count($this->migrations->getNewMigrations());
        } catch (\Throwable $exception) {
            return new RequirementCheck($label, false, sprintf('Impossible de lire l\'état des migrations : %s', $exception->getMessage()));
        }

        return new RequirementCheck(
            $label,
            0 === $pending,
            0 === $pending ? '' : sprintf(
                '%d migration%s en attente : lancez php bin/console doctrine:migrations:migrate sur le serveur.',
                $pending,
                $pending > 1 ? 's' : '',
            ),
        );
    }
}
