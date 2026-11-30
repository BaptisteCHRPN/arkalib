<?php

namespace App\Tests\Command;

use App\Service\InstallationToken;
use App\Tests\InstanceSettingsTrait;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `arkalib:install` : affiche le jeton que l'assistant exigera.
 *
 * CommandTester lance la commande comme dans un terminal et garde ce
 * qu'elle affiche. En test, le jeton est écrit dans var/cache/test/.
 */
final class InstallCommandTest extends KernelTestCase
{
    use InstanceSettingsTrait;

    private CommandTester $tester;

    protected function setUp(): void
    {
        self::bootKernel();
        $application = new Application(self::$kernel);
        $this->tester = new CommandTester($application->find('arkalib:install'));
    }

    protected function tearDown(): void
    {
        static::getContainer()->get(InstallationToken::class)->destroy();
        parent::tearDown();
    }

    public function testItShowsATokenThatTheWizardWillAccept(): void
    {
        $this->removeInstanceSettings();

        $this->tester->execute([]);

        $this->assertSame(Command::SUCCESS, $this->tester->getStatusCode());
        $output = $this->tester->getDisplay();
        $this->assertStringContainsString('/installation', $output);
        $this->assertMatchesRegularExpression('/\b[0-9a-f]{32}\b/', $output);
        preg_match('/\b([0-9a-f]{32})\b/', $output, $matches);
        $this->assertTrue(static::getContainer()->get(InstallationToken::class)->isValid($matches[1]));
    }

    /** Une instance installée n'a plus d'assistant : pas de jeton à donner. */
    public function testItRefusesOnAnInstalledInstance(): void
    {
        $this->tester->execute([]);

        $this->assertSame(Command::FAILURE, $this->tester->getStatusCode());
        $this->assertStringContainsString('déjà installé', $this->tester->getDisplay());
        $this->assertFalse(static::getContainer()->get(InstallationToken::class)->exists());
    }
}
