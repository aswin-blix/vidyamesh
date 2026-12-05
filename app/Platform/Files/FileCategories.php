<?php

namespace App\Platform\Files;

use App\Platform\Modules\Ownership;
use InvalidArgumentException;

/** The file categories modules accept. */
final class FileCategories
{
    /** A module's categories are left out and refused while the module is off (decision 80). */
    public const KIND = 'file_category';

    /** @var array<string, FileCategory> */
    private static array $categories = [];

    public static function define(FileCategory $category): void
    {
        self::$categories[$category->key] = $category;
        Ownership::record(self::KIND, $category->key);
    }

    public static function get(string $key): FileCategory
    {
        $category = self::$categories[$key] ?? throw new InvalidArgumentException("No file category [{$key}] is defined.");
        Ownership::require(self::KIND, $key);

        return $category;
    }

    public static function has(string $key): bool
    {
        return isset(self::$categories[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(Ownership::only(self::KIND, self::$categories));
    }
}
