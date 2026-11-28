<?php

namespace App\Tests\Service;

use App\Entity\InstanceSettings;
use App\Service\InstanceSettingsProvider;
use App\Service\SenderAddress;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * L'expéditeur de tous les e-mails de l'application.
 *
 * Le gestionnaire d'entités est un « stub » : une fausse version programmée
 * pour renvoyer la ligne de réglages voulue, sans base de données.
 */
final class SenderAddressTest extends TestCase
{
    private const ENV_ADDRESS = 'noreply@arkalib.example';
    private const ENV_NAME = 'Arkalib';

    private function senderFor(InstanceSettings $settings): SenderAddress
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('find')->willReturn($settings);

        return new SenderAddress(
            new InstanceSettingsProvider($entityManager, new NullLogger()),
            self::ENV_ADDRESS,
            self::ENV_NAME,
        );
    }

    public function testWithoutSettingsTheValuesFromEnvApply(): void
    {
        $address = $this->senderFor(new InstanceSettings())->address();

        $this->assertSame(self::ENV_ADDRESS, $address->getAddress());
        $this->assertSame(self::ENV_NAME, $address->getName());
    }

    public function testTheSettingsWinOverEnv(): void
    {
        $settings = (new InstanceSettings())
            ->setSenderName('Les Lilas')
            ->setSenderEmail('compta@lilas.example');

        $address = $this->senderFor($settings)->address();

        $this->assertSame('compta@lilas.example', $address->getAddress());
        $this->assertSame('Les Lilas', $address->getName());
    }

    /** Les deux réglages sont indépendants : on peut n'en remplir qu'un. */
    public function testEachSettingFallsBackOnItsOwn(): void
    {
        $nameOnly = $this->senderFor((new InstanceSettings())->setSenderName('Les Lilas'))->address();
        $this->assertSame(self::ENV_ADDRESS, $nameOnly->getAddress());
        $this->assertSame('Les Lilas', $nameOnly->getName());

        $emailOnly = $this->senderFor((new InstanceSettings())->setSenderEmail('compta@lilas.example'))->address();
        $this->assertSame('compta@lilas.example', $emailOnly->getAddress());
        $this->assertSame(self::ENV_NAME, $emailOnly->getName());
    }
}
