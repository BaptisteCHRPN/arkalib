<?php

namespace App\Tests\Validator;

use App\Validator\Siret;
use App\Validator\SiretValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * Le branchement du validateur sur SirenSiretFormat : les règles de forme
 * elles-mêmes sont couvertes par SirenSiretFormatTest, on n'en reprend ici
 * que quelques cas représentatifs.
 *
 * @extends ConstraintValidatorTestCase<SiretValidator>
 */
final class SiretValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): SiretValidator
    {
        return new SiretValidator();
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function acceptedValues(): iterable
    {
        yield 'SIRET d\'un siège' => ['55203253400703'];
        // Établissement fermé : la forme est bonne. L'état « fermé » vient
        // de l'API et ne donne qu'un avertissement, jamais un refus.
        yield 'SIRET d\'un établissement secondaire fermé' => ['47941722200029'];
        yield 'La Poste, somme multiple de 5' => ['35600000049837'];
        // Facultatif : un SIRET vide veut dire « adresse du siège ».
        yield 'null' => [null];
        yield 'chaîne vide' => [''];
    }

    #[DataProvider('acceptedValues')]
    public function testAcceptedValueRaisesNoViolation(?string $value): void
    {
        $this->validator->validate($value, new Siret());

        $this->assertNoViolation();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'faute de frappe' => ['47941722200028'];
        yield 'un SIREN dans le champ SIRET' => ['552032534'];
        yield 'somme multiple de 5 hors La Poste' => ['55203253400704'];
        // Le validateur ne normalise pas : c'est le formulaire qui retire
        // les espaces avant la validation.
        yield 'saisie non normalisée' => ['552 032 534 00703'];
    }

    #[DataProvider('rejectedValues')]
    public function testRejectedValueRaisesExactlyOneViolation(string $value): void
    {
        $constraint = new Siret();

        $this->validator->validate($value, $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testMessageCanBeCustomized(): void
    {
        $constraint = new Siret();
        $constraint->message = 'Message propre à ce formulaire.';

        $this->validator->validate('47941722200028', $constraint);

        $this->buildViolation('Message propre à ce formulaire.')->assertRaised();
    }

    /**
     * Erreur du développeur : le validateur branché sur une autre contrainte.
     */
    public function testOtherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('55203253400703', new NotBlank());
    }

    /**
     * Erreur du développeur : la contrainte posée sur une propriété qui
     * n'est pas une chaîne.
     */
    public function testNonStringValueIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(55203253400703, new Siret());
    }
}
