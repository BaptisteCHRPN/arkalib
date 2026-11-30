<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le jeton qui protège l'assistant d'installation.
 *
 * `arkalib:install` le génère et l'affiche ; l'assistant l'exige au premier
 * écran, puis le détruit une fois l'instance verrouillée.
 *
 * Gardé dans un fichier de `var/`, pas en base : l'assistant doit pouvoir le
 * vérifier même quand la base est injoignable, puisque c'est justement ce que
 * son écran des prérequis doit signaler. Le fichier ne contient que
 * l'empreinte (SHA-256) : le lire ne permet pas d'entrer. `var/` est hors de
 * `public/`, aucune URL n'y mène.
 */
final class InstallationToken
{
    public function __construct(
        #[Autowire(param: 'installation_token_file')] private string $file,
    ) {}

    /** Crée un nouveau jeton (le précédent cesse de valoir) et le renvoie en clair. */
    public function generate(): string
    {
        $token = bin2hex(random_bytes(16));

        $directory = \dirname($this->file);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($this->file, $this->fingerprint($token), \LOCK_EX);
        // Lisible par le serveur web même si la commande a été lancée par un
        // autre utilisateur : il n'y a que l'empreinte à lire.
        @chmod($this->file, 0644);

        return $token;
    }

    public function exists(): bool
    {
        return is_file($this->file);
    }

    public function isValid(string $token): bool
    {
        $token = trim($token);

        if ('' === $token || !$this->exists()) {
            return false;
        }

        // hash_equals : comparaison en temps constant, qui ne trahit pas par
        // sa durée combien de caractères étaient justes.
        return hash_equals(trim((string) file_get_contents($this->file)), $this->fingerprint($token));
    }

    public function destroy(): void
    {
        if ($this->exists()) {
            unlink($this->file);
        }
    }

    private function fingerprint(string $token): string
    {
        return hash('sha256', $token);
    }
}
