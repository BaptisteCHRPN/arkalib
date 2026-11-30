<?php

namespace App\Tests\Form;

use App\Form\InstanceSettingsType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

/**
 * Un seul formulaire pour les réglages, découpé en sections : le back-office
 * les affiche toutes, l'assistant d'installation une par écran.
 */
final class InstanceSettingsTypeTest extends KernelTestCase
{
    /** @return list<string> */
    private function fieldsOf(?string $section): array
    {
        self::bootKernel();
        $form = static::getContainer()->get(FormFactoryInterface::class)
            ->create(InstanceSettingsType::class, null, ['section' => $section]);

        return array_keys(array_filter($form->all(), static fn ($child) => '_token' !== $child->getName()));
    }

    public static function sections(): iterable
    {
        yield 'identité' => ['identity', ['tagline', 'contactEmail']];
        yield 'politique d\'accès' => ['access', ['registrationPolicy', 'emailVerificationRequired', 'organizationCreationPolicy']];
        yield 'e-mails' => ['emails', ['senderName', 'senderEmail']];
    }

    /** @param list<string> $expected */
    #[DataProvider('sections')]
    public function testASectionHoldsOnlyItsFields(string $section, array $expected): void
    {
        $this->assertSame($expected, $this->fieldsOf($section));
    }

    /** Le back-office : toutes les sections, dans l'ordre de la page. */
    public function testWithoutASectionEveryFieldIsThere(): void
    {
        $this->assertSame([
            'tagline', 'contactEmail',
            'registrationPolicy', 'emailVerificationRequired', 'organizationCreationPolicy',
            'senderName', 'senderEmail',
        ], $this->fieldsOf(null));
    }

    public function testAnUnknownSectionIsRefused(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->fieldsOf('inconnue');
    }
}
