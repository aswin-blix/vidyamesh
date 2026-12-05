<?php

namespace App\Platform\Messaging;

use InvalidArgumentException;

/**
 * Fills {{ name }} placeholders. Message texts are plain: no loops, no code, nothing a school
 * could use to reach data (document templates have their own sandboxed engine).
 */
final class TemplateText
{
    /** @param array<string, string> $variables */
    public static function render(string $text, array $variables): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/', function (array $match) use ($variables): string {
            if (! array_key_exists($match[1], $variables)) {
                throw new InvalidArgumentException("The message text uses {{ {$match[1]} }}, which was not given.");
            }

            return $variables[$match[1]];
        }, $text);
    }

    /** @return list<string> the placeholder names a text uses */
    public static function placeholders(string $text): array
    {
        preg_match_all('/\{\{\s*([a-z][a-z0-9_]*)\s*\}\}/', $text, $matches);

        return array_values(array_unique($matches[1]));
    }
}
