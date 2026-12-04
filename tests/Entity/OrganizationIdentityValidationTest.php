<?php

namespace App\Tests\Entity;

use App\Entity\Organization;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Règles de validation de la fiche d'identité d'une organisation (SIREN,
 * SIRET, RNA, adresse). On passe par le vrai validateur de Symfony, pour
 * vérifier que les attributs sont bien lus sur l'entité, mais sans base :
 * l'organisation n'est jamais enregistrée.
 */
final class OrganizationIdentityValidationTest extends KernelTestCase
{
    private ValidatorInterface $validator;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->validator = static::getContainer()->get(ValidatorInterface::class);
    }

    public function testOrganizationWithoutIdentityIsValid(): void
    {
        $this->assertSame([], $this->violations($this->organization()));
    }

    public function testMatchingSirenAndSiretAreValid(): void
    {
        $organization = $this->organization()
            ->setSiren('552032534')
            ->setSiret('55203253400703');

        $this->assertSame([], $this->violations($organization));
    }

    /** Un SIREN seul : l'adresse enregistrée est celle du siège. */
    public function testSirenWithoutSiretIsValid(): void
    {
        $this->assertSame([], $this->violations($this->organization()->setSiren('552032534')));
    }

    public function testInvalidSirenIsRejected(): void
    {
        $violations = $this->violations($this->organization()->setSiren('552032535'));

        $this->assertSame(['siren'], array_keys($violations));
    }

    public function testSiretOfAnotherStructureIsRejected(): void
    {
        $organization = $this->organization()
            ->setSiren('552032534')
            ->setSiret('47941722200029');

        $violations = $this->violations($organization);

        $this->assertSame(['siret'], array_keys($violations));
        $this->assertStringContainsString('ne correspond pas au SIREN', $violations['siret'][0]);
    }

    public function testSiretWithoutSirenIsRejected(): void
    {
        $violations = $this->violations($this->organization()->setSiret('55203253400703'));

        $this->assertSame(['siret'], array_keys($violations));
        $this->assertStringContainsString('Saisissez aussi le SIREN', $violations['siret'][0]);
    }

    /**
     * Un SIRET mal formé ne reçoit qu'un message, celui de la forme : la
     * cohérence avec le SIREN n'a de sens que pour un SIRET bien formé.
     */
    public function testMalformedSiretGetsOnlyOneMessage(): void
    {
        $organization = $this->organization()
            ->setSiren('552032534')
            ->setSiret('55203253400704');

        $violations = $this->violations($organization);

        $this->assertSame(['siret'], array_keys($violations));
        $this->assertCount(1, $violations['siret']);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function rnas(): iterable
    {
        yield 'RNA ordinaire' => ['W751234567', true];
        yield 'RNA de Corse-du-Sud' => ['W2A1234567', true];
        yield 'RNA de Haute-Corse' => ['W2B1234567', true];
        // Le formulaire mettra la saisie en majuscules avant la validation.
        yield 'minuscules' => ['w751234567', false];
        yield 'sans le W' => ['751234567', false];
        yield 'un caractère en moins' => ['W75123456', false];
        yield 'un caractère en trop' => ['W7512345678', false];
    }

    #[DataProvider('rnas')]
    public function testRna(string $rna, bool $expectedValid): void
    {
        $violations = $this->violations($this->organization()->setRna($rna));

        $this->assertSame($expectedValid ? [] : ['rna'], array_keys($violations));
    }

    /** Au-delà de la taille de la colonne, MySQL refuserait l'enregistrement. */
    public function testTooLongCityIsRejected(): void
    {
        $violations = $this->violations($this->organization()->setCity(str_repeat('a', 101)));

        $this->assertSame(['city'], array_keys($violations));
    }

    private function organization(): Organization
    {
        return (new Organization())
            ->setName('Association test')
            ->setSlug('association-test');
    }

    /**
     * Les messages d'erreur rangés par propriété, plus lisibles en cas
     * d'échec qu'une liste d'objets.
     *
     * @return array<string, list<string>>
     */
    private function violations(Organization $organization): array
    {
        $messages = [];

        foreach ($this->validator->validate($organization) as $violation) {
            $messages[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $messages;
    }
}
