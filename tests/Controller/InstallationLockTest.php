<?php

namespace App\Tests\Controller;

use App\Entity\InstanceSettings;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Tant que l'instance n'est pas installée, toute page mène à l'assistant.
 * « Installée » : la ligne de réglages existe et installedAt est renseigné.
 *
 * La ligne semée par tests/bootstrap.php est supprimée dans la transaction
 * du test : les autres tests la retrouvent intacte.
 */
final class InstallationLockTest extends WebTestCase
{
    use InstanceSettingsTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    /** Une ligne enregistrée par l'assistant, mais qu'il n'a pas menée à terme. */
    private function startedButNotInstalled(): void
    {
        $this->removeInstanceSettings();
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new InstanceSettings());
        $entityManager->flush();
    }

    public static function ordinaryPages(): iterable
    {
        yield 'accueil' => ['/'];
        yield 'connexion' => ['/login'];
        yield 'inscription' => ['/register'];
        yield 'espace membre' => ['/dashboard'];
        yield 'back-office' => ['/admin/backoffice'];
    }

    #[DataProvider('ordinaryPages')]
    public function testWithoutSettingsEveryPageLeadsToTheWizard(string $url): void
    {
        $this->removeInstanceSettings();

        $this->client->request('GET', $url);

        $this->assertResponseRedirects('/installation');
    }

    public function testAnUnfinishedWizardStillLocksTheInstance(): void
    {
        $this->startedButNotInstalled();

        $this->client->request('GET', '/login');

        $this->assertResponseRedirects('/installation');
    }

    public function testTheWizardItselfIsReachableBeforeInstallation(): void
    {
        $this->removeInstanceSettings();

        $this->client->request('GET', '/installation');

        $this->assertResponseIsSuccessful();
    }

    public function testOnceInstalledTheWizardNoLongerExists(): void
    {
        $this->client->request('GET', '/installation');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testOnceInstalledPagesAreServedNormally(): void
    {
        $this->client->request('GET', '/login');

        $this->assertResponseIsSuccessful();
    }
}
