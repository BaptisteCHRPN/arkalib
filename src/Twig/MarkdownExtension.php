<?php

namespace App\Twig;

use League\CommonMark\CommonMarkConverter;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

/**
 * `{{ texte|safe_markdown }}` : du Markdown rendu en HTML, sans HTML brut.
 *
 * Le texte vient d'un administrateur, mais s'affiche à des visiteurs : le HTML
 * qu'il contiendrait est échappé (affiché tel quel) et les liens dangereux
 * (javascript:, data:…) sont neutralisés. Ce qui sort du convertisseur est
 * donc sûr, d'où `is_safe`.
 */
final class MarkdownExtension extends AbstractExtension
{
    private ?CommonMarkConverter $converter = null;

    public function getFilters(): array
    {
        return [
            new TwigFilter('safe_markdown', [$this, 'toHtml'], ['is_safe' => ['html']]),
        ];
    }

    public function toHtml(?string $markdown): string
    {
        $this->converter ??= new CommonMarkConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);

        return $this->converter->convert((string) $markdown)->getContent();
    }
}
