<?php

namespace App\Platform\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * The kinds of record the log can be filtered by, and the model behind each, so a
 * record's page can ask for its own history by its public ID. Each area registers
 * its own kinds in its service provider.
 */
final class AuditSubjects
{
    /** @var array<string, class-string<Model>> */
    private static array $types = [];

    /** @param class-string<Model> $model */
    public static function register(string $type, string $model): void
    {
        self::$types[$type] = $model;
    }

    /** @return class-string<Model>|null */
    public static function model(string $type): ?string
    {
        return self::$types[$type] ?? null;
    }

    /** @return list<string> */
    public static function types(): array
    {
        $types = array_keys(self::$types);
        sort($types);

        return $types;
    }
}
