<?php

namespace App\Tests\Service;

use App\Entity\InstanceSettings;
use App\Service\InstanceSettingsProvider;
use App\Tests\InstanceSettingsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests d'intégration : le noyau Symfony est démarré et la base de test est
 * réelle. Elle contient la ligne semée par tests/bootstrap.php ; chaque test
 * tourne dans une transaction que DAMA annule à la fin, si bien qu'un test
 * peut la modifier ou la supprimer sans gêner les autres.
 */
final class InstanceSettingsProviderTest extends KernelTestCase
{
    use InstanceSettingsTrait;

    private EntityManagerInterface $entityManager;
    private InstanceSettingsProvider $provider;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->provider = static::getContainer()->get(InstanceSettingsProvider::class);
    }

    public function testWithoutARowTheDefaultsAreReadAndNothingIsWritten(): void
    {
        $this->removeInstanceSettings();

        $settings = $this->provider->settings();

        $this->assertSame('Les budgets de votre association, sans jargon comptable.', $settings->getTagline());
        $this->assertFalse($this->entityManager->contains($settings), 'lire ne doit rien enregistrer');
        $this->assertNull($this->entityManager->find(InstanceSettings::class, InstanceSettings::SINGLETON_ID));
    }

    public function testTheStoredRowIsRead(): void
    {
        $this->instanceSettings()->setTagline('Les comptes du quartier, en clair.');
        $this->saveInstanceSettings();
        $this->entityManager->clear();

        $this->assertSame('Les comptes du quartier, en clair.', $this->provider->settings()->getTagline());
    }

    /**
     * La variable Twig interroge le service à chaque page, parfois plusieurs
     * fois : une seule lecture par requête.
     */
    public function testTheRowIsReadOncePerRequest(): void
    {
        $this->assertSame($this->provider->settings(), $this->provider->settings());
    }

    /**
     * Entre deux requêtes d'un même processus (worker), Symfony appelle
     * reset() : la requête suivante doit voir les réglages à jour.
     */
    public function testResetForcesANewRead(): void
    {
        $this->removeInstanceSettings();
        $before = $this->provider->settings();

        $this->entityManager->persist((new InstanceSettings())->setTagline('Nouveau slogan.'));
        $this->entityManager->flush();
        $this->provider->reset();

        $this->assertNotSame($before, $this->provider->settings());
        $this->assertSame('Nouveau slogan.', $this->provider->settings()->getTagline());
    }

    /**
     * Avant les migrations, la table n'existe pas. L'assistant d'installation
     * doit pourtant pouvoir s'afficher pour le dire : on lit les valeurs par
     * défaut au lieu de planter.
     *
     * Le gestionnaire d'entités est ici un « stub » : une fausse version que
     * l'on programme pour lever l'erreur qu'une table absente provoquerait.
     */
    public function testAnUnreachableTableFallsBackToTheDefaults(): void
    {
        $tableMissing = new class('Table instance_settings absente') extends \RuntimeException implements \Doctrine\DBAL\Exception {};
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willThrowException($tableMissing);

        $provider = new InstanceSettingsProvider($entityManager, new NullLogger());

        $this->assertSame('Les budgets de votre association, sans jargon comptable.', $provider->settings()->getTagline());
    }
}
