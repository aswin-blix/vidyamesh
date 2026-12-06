<?php

namespace App\Platform\Imports;

use App\Platform\Modules\Ownership;
use InvalidArgumentException;

/** The importers modules offer (decision 84). A module's importers are refused while it is off. */
final class Importers
{
    public const KIND = 'importer';

    /** @var array<string, ImporterDefinition> */
    private static array $definitions = [];

    public static function define(ImporterDefinition $definition): void
    {
        self::$definitions[$definition->key] = $definition;
        Ownership::record(self::KIND, $definition->key);
    }

    public static function get(string $key): ImporterDefinition
    {
        $definition = self::$definitions[$key] ?? throw new InvalidArgumentException("No importer [{$key}] is defined.");
        Ownership::require(self::KIND, $key);

        return $definition;
    }

    public static function has(string $key): bool
    {
        return isset(self::$definitions[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return array<string, ImporterDefinition> */
    public static function all(): array
    {
        return Ownership::only(self::KIND, self::$definitions);
    }
}
