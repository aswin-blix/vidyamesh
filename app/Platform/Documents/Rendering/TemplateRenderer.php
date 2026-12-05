<?php

namespace App\Platform\Documents\Rendering;

use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

/**
 * Fills a school's template with a document's data, in Twig's sandbox (decision 69): a few
 * tags and listed filters, no functions, no methods or properties, everything escaped.
 * Throws Twig's errors; the caller turns them into a message for the editor.
 */
final class TemplateRenderer
{
    public const MAX_BYTES = 200_000;

    private const TAGS = ['if', 'for', 'set'];

    private const FILTERS = ['escape', 'e', 'upper', 'lower', 'title', 'capitalize', 'default', 'length', 'join', 'first', 'last', 'nl2br', 'trim', 'round'];

    /** @param array<string, mixed> $variables */
    public function render(string $template, array $variables): string
    {
        $twig = new Environment(new ArrayLoader(['document' => $template]), [
            'autoescape' => 'html',
            'strict_variables' => true,
            'cache' => false,
        ]);
        $twig->addExtension(new DocumentFilters);
        $twig->addExtension(new SandboxExtension(new SecurityPolicy(self::TAGS, [...self::FILTERS, ...DocumentFilters::NAMES], [], [], []), true));

        return $twig->render('document', $variables);
    }
}
