<?php

namespace App\Tests\Entity;

use App\Entity\InstanceSettings;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\RegistrationPolicy;
use PHPUnit\Framework\TestCase;

final class InstanceSettingsTest extends TestCase
{
    /**
     * Les valeurs par défaut reproduisent le comportement d'Arkalib avant
     * l'existence des réglages : une instance que personne n'a configurée
     * doit se comporter exactement comme avant.
     */
    public function testDefaultsMatchTheBehaviourBeforeSettingsExisted(): void
    {
        $settings = new InstanceSettings();

        $this->assertSame('Les budgets de votre association, sans jargon comptable.', $settings->getTagline());
        $this->assertNull($settings->getContactEmail());

        $this->assertSame(RegistrationPolicy::OPEN, $settings->getRegistrationPolicy());
        $this->assertTrue($settings->isEmailVerificationRequired());
        $this->assertSame(OrganizationCreationPolicy::EVERYONE, $settings->getOrganizationCreationPolicy());

        $this->assertNull($settings->getSenderName(), 'null : on garde MAILER_FROM_NAME');
        $this->assertNull($settings->getSenderEmail(), 'null : on garde MAILER_FROM_ADDRESS');
    }

    /** Le rapport d'état du back-office signalera un e-mail de test jamais envoyé. */
    public function testATestEmailIsRecordedWhenSent(): void
    {
        $settings = new InstanceSettings();
        $this->assertNull($settings->getTestEmailSentAt());
        $before = new \DateTimeImmutable();

        $settings->markTestEmailSent();

        $this->assertGreaterThanOrEqual($before, $settings->getTestEmailSentAt());
    }

    public function testANewInstanceIsNotInstalled(): void
    {
        $settings = new InstanceSettings();

        $this->assertNull($settings->getInstalledAt());
        $this->assertFalse($settings->isInstalled());
    }

    public function testMarkingAsInstalledRecordsTheMoment(): void
    {
        $settings = new InstanceSettings();
        $before = new \DateTimeImmutable();

        $settings->markAsInstalled();

        $this->assertTrue($settings->isInstalled());
        $this->assertGreaterThanOrEqual($before, $settings->getInstalledAt());
    }

    /**
     * Une seule ligne par instance : l'identifiant est fixe, si bien qu'une
     * seconde insertion échouerait sur la clé primaire au lieu de créer un
     * doublon silencieux.
     */
    public function testTheIdentifierIsAlwaysTheSame(): void
    {
        $this->assertSame(InstanceSettings::SINGLETON_ID, (new InstanceSettings())->getId());
        $this->assertSame((new InstanceSettings())->getId(), (new InstanceSettings())->getId());
    }

    public function testPoliciesHaveFrenchLabels(): void
    {
        $this->assertSame('Ouvertes à tous', RegistrationPolicy::OPEN->label());
        $this->assertSame('Sur invitation uniquement', RegistrationPolicy::INVITATION->label());
        $this->assertSame('Fermées', RegistrationPolicy::CLOSED->label());

        $this->assertSame('Tous les membres', OrganizationCreationPolicy::EVERYONE->label());
        // « de l'instance » : pas les administrateurs d'une association.
        $this->assertSame('Les administrateurs de l\'instance uniquement', OrganizationCreationPolicy::INSTANCE_ADMINS->label());
    }
}
