<?php

namespace App\Tests\Service;

use App\Service\InstallationToken;
use PHPUnit\Framework\TestCase;

/**
 * Le jeton qui protège l'assistant d'installation. Test unitaire : un vrai
 * fichier, mais dans un dossier temporaire propre à chaque test.
 */
final class InstallationTokenTest extends TestCase
{
    private string $file;
    private InstallationToken $token;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/arkalib-test-' . bin2hex(random_bytes(4)) . '/installation_token';
        $this->token = new InstallationToken($this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @rmdir(dirname($this->file));
    }

    public function testAGeneratedTokenIsAccepted(): void
    {
        $value = $this->token->generate();

        $this->assertTrue($this->token->isValid($value));
    }

    public function testAnyOtherValueIsRefused(): void
    {
        $this->token->generate();

        $this->assertFalse($this->token->isValid('pas-le-bon'));
        $this->assertFalse($this->token->isValid(''));
    }

    /** Copié-collé depuis un terminal : les espaces autour ne comptent pas. */
    public function testSurroundingSpacesAreIgnored(): void
    {
        $value = $this->token->generate();

        $this->assertTrue($this->token->isValid("  $value\n"));
    }

    /** Lire le fichier ne doit pas suffire à entrer : il n'en garde que l'empreinte. */
    public function testTheFileDoesNotContainTheToken(): void
    {
        $value = $this->token->generate();

        $this->assertFileExists($this->file);
        $this->assertStringNotContainsString($value, (string) file_get_contents($this->file));
    }

    /**
     * Lancée par un autre utilisateur que le serveur web (root, déploiement),
     * la commande doit laisser le fichier lisible par lui.
     */
    public function testTheFileIsReadableByOthers(): void
    {
        if ('\\' === \DIRECTORY_SEPARATOR) {
            $this->markTestSkipped('Les permissions Unix n\'existent pas sous Windows.');
        }

        $this->token->generate();

        $this->assertSame('0644', substr(sprintf('%o', fileperms($this->file)), -4));
    }

    public function testGeneratingAgainReplacesThePreviousToken(): void
    {
        $first = $this->token->generate();
        $second = $this->token->generate();

        $this->assertNotSame($first, $second);
        $this->assertFalse($this->token->isValid($first));
        $this->assertTrue($this->token->isValid($second));
    }

    public function testWithoutAFileNothingIsAccepted(): void
    {
        $this->assertFalse($this->token->exists());
        $this->assertFalse($this->token->isValid('quoi-que-ce-soit'));
    }

    public function testADestroyedTokenIsNoLongerAccepted(): void
    {
        $value = $this->token->generate();

        $this->token->destroy();

        $this->assertFalse($this->token->exists());
        $this->assertFalse($this->token->isValid($value));
    }

    public function testDestroyingWithoutAFileIsHarmless(): void
    {
        $this->token->destroy();

        $this->assertFalse($this->token->exists());
    }
}
