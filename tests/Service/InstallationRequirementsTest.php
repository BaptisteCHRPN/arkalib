<?php

namespace App\Tests\Service;

use App\Model\RequirementCheck;
use App\Service\InstallationRequirements;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Metadata\AvailableMigration;
use Doctrine\Migrations\Metadata\AvailableMigrationsList;
use Doctrine\Migrations\Version\MigrationStatusCalculator;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * L'écran des prérequis de l'assistant. Test unitaire : la connexion et le
 * calcul des migrations sont des « stubs », de fausses versions programmées
 * pour simuler une base joignable ou non, à jour ou non.
 */
final class InstallationRequirementsTest extends TestCase
{
    private function requirements(
        string $phpVersion = '8.3.0',
        string $driver = 'pdo_sqlite',
        bool $databaseReachable = true,
        int $pendingMigrations = 0,
        ?string $varDirectory = null,
    ): InstallationRequirements {
        $connection = $this->createStub(Connection::class);
        $connection->method('getParams')->willReturn(['driver' => $driver]);
        if (!$databaseReachable) {
            $connection->method('fetchOne')->willThrowException(new \RuntimeException('Connection refused'));
        }

        $migrations = $this->createStub(MigrationStatusCalculator::class);
        $migrations->method('getNewMigrations')->willReturn(new AvailableMigrationsList(
            // range(1, 0) vaut [1, 0], pas [] : d'où la condition.
            array_map(fn (int $i) => $this->pendingMigration($i, $connection), $pendingMigrations > 0 ? range(1, $pendingMigrations) : [])
        ));

        return new InstallationRequirements(
            $connection,
            $migrations,
            $varDirectory ?? sys_get_temp_dir(),
            $phpVersion,
        );
    }

    private function pendingMigration(int $number, Connection $connection): AvailableMigration
    {
        $migration = new class($connection, new NullLogger()) extends AbstractMigration {
            public function up(\Doctrine\DBAL\Schema\Schema $schema): void {}
        };

        return new AvailableMigration(new Version('DoctrineMigrations\\Version' . $number), $migration);
    }

    /** @param list<RequirementCheck> $checks */
    private function find(array $checks, string $label): RequirementCheck
    {
        foreach ($checks as $check) {
            if (str_contains($check->label, $label)) {
                return $check;
            }
        }

        $this->fail(sprintf('Aucune vérification « %s ».', $label));
    }

    public function testEverythingPassesOnAHealthyServer(): void
    {
        $requirements = $this->requirements();

        $this->assertTrue($requirements->allPassed($requirements->check()));
        $this->assertCount(5, $requirements->check());
    }

    public function testAnOldPhpFails(): void
    {
        $requirements = $this->requirements(phpVersion: '8.1.27');
        $check = $this->find($requirements->check(), 'PHP');

        $this->assertFalse($check->passed);
        $this->assertStringContainsString('8.1.27', $check->help);
        $this->assertFalse($requirements->allPassed($requirements->check()));
    }

    /** Le pilote de la base vient de DATABASE_URL : son extension est exigée. */
    public function testTheDatabaseDriverExtensionIsRequired(): void
    {
        $check = $this->find($this->requirements(driver: 'pdo_inexistant')->check(), 'Extensions');

        $this->assertFalse($check->passed);
        $this->assertStringContainsString('pdo_inexistant', $check->help);
    }

    public function testAnUnwritableVarDirectoryFails(): void
    {
        $check = $this->find($this->requirements(varDirectory: '/dossier/qui/n/existe/pas')->check(), 'var/');

        $this->assertFalse($check->passed);
    }

    public function testAnUnreachableDatabaseFailsAndSaysWhy(): void
    {
        $checks = $this->requirements(databaseReachable: false)->check();

        $database = $this->find($checks, 'Base de données');
        $this->assertFalse($database->passed);
        $this->assertStringContainsString('DATABASE_URL', $database->help);
        $this->assertStringContainsString('Connection refused', $database->help);

        // Sans base, l'état des migrations ne peut pas être lu.
        $migrations = $this->find($checks, 'Migrations');
        $this->assertFalse($migrations->passed);
        $this->assertStringContainsString('base', $migrations->help);
    }

    public function testPendingMigrationsFailAndGiveTheCommand(): void
    {
        $check = $this->find($this->requirements(pendingMigrations: 2)->check(), 'Migrations');

        $this->assertFalse($check->passed);
        $this->assertStringContainsString('2 migrations', $check->help);
        $this->assertStringContainsString('doctrine:migrations:migrate', $check->help);
    }
}
