<?php

namespace App\Platform\Documents;

use App\Platform\Modules\Ownership;
use InvalidArgumentException;

/** The document types modules declare. */
final class DocumentTypes
{
    public const LANGUAGES = ['en', 'ta', 'hi'];

    /** A module's document types are left out and refused while the module is off (decision 80). */
    public const KIND = 'document_type';

    /** @var array<string, DocumentType> */
    private static array $types = [];

    /** Every template is also given these: the school's details and the document's number, date and code. */
    public const BUILT_IN = ['school', 'document'];

    public static function define(DocumentType $type): void
    {
        foreach ($type->fields as $field) {
            if (in_array(explode('.', $field->path)[0], self::BUILT_IN, true)) {
                throw new InvalidArgumentException("Document type [{$type->key}] cannot declare [{$field->path}]: that name is built in.");
            }
        }

        self::$types[$type->key] = $type;
        Ownership::record(self::KIND, $type->key);
    }

    public static function get(string $key): DocumentType
    {
        $type = self::$types[$key] ?? throw new InvalidArgumentException("No document type [{$key}] is defined.");
        Ownership::require(self::KIND, $key);

        return $type;
    }

    /** The type whether or not its module is on: only for naming a document already issued. */
    public static function declared(string $key): ?DocumentType
    {
        return self::$types[$key] ?? null;
    }

    public static function has(string $key): bool
    {
        return isset(self::$types[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return array<string, DocumentType> */
    public static function all(): array
    {
        ksort(self::$types);

        return Ownership::only(self::KIND, self::$types);
    }

    /** @return ?array{html: string, css: ?string} the shipped default for a language, or null if there is none */
    public static function defaultTemplate(DocumentType $type, string $language): ?array
    {
        $html = $type->templateDirectory."/{$language}.html";

        if (! in_array($language, self::LANGUAGES, true) || ! is_file($html)) {
            return null;
        }

        $css = $type->templateDirectory.'/style.css';

        return ['html' => (string) file_get_contents($html), 'css' => is_file($css) ? (string) file_get_contents($css) : null];
    }
}
