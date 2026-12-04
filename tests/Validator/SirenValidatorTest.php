<?php

namespace App\Tests\Validator;

use App\Validator\Siren;
use App\Validator\SirenValidator;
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
 * @extends ConstraintValidatorTestCase<SirenValidator>
 */
final class SirenValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): SirenValidator
    {
        return new SirenValidator();
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function acceptedValues(): iterable
    {
        yield 'SIREN valide' => ['552032534'];
        yield 'SIREN de La Poste' => ['356000000'];
        // Facultatif : rien de saisi, rien à reprocher.
        yield 'null' => [null];
        yield 'chaîne vide' => [''];
    }

    #[DataProvider('acceptedValues')]
    public function testAcceptedValueRaisesNoViolation(?string $value): void
    {
        $this->validator->validate($value, new Siren());

        $this->assertNoViolation();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedValues(): iterable
    {
        yield 'faute de frappe' => ['552032535'];
        yield 'un SIRET dans le champ SIREN' => ['55203253400703'];
        // Le validateur ne normalise pas : c'est le formulaire qui retire
        // les espaces avant la validation.
        yield 'saisie non normalisée' => ['552 032 534'];
    }

    #[DataProvider('rejectedValues')]
    public function testRejectedValueRaisesExactlyOneViolation(string $value): void
    {
        $constraint = new Siren();

        $this->validator->validate($value, $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
    }

    public function testMessageCanBeCustomized(): void
    {
        $constraint = new Siren();
        $constraint->message = 'Message propre à ce formulaire.';

        $this->validator->validate('552032535', $constraint);

        $this->buildViolation('Message propre à ce formulaire.')->assertRaised();
    }

    /**
     * Erreur du développeur : le validateur branché sur une autre contrainte.
     */
    public function testOtherConstraintIsRefused(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('552032534', new NotBlank());
    }

    /**
     * Erreur du développeur : la contrainte posée sur une propriété qui
     * n'est pas une chaîne.
     */
    public function testNonStringValueIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(552032534, new Siren());
    }
}
