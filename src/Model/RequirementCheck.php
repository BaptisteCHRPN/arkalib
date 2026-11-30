<?php

namespace App\Model;

/**
 * Une ligne de l'écran des prérequis : ce qui est vérifié, le résultat, et
 * quoi faire quand ça échoue.
 */
final readonly class RequirementCheck
{
    public function __construct(
        public string $label,
        public bool $passed,
        public string $help = '',
    ) {}
}
