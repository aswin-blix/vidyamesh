<?php

namespace App\Platform\Tenancy\Support;

use App\Platform\Tenancy\Exceptions\SlugNotAllowed;

/** Checks a slug before it becomes part of a host name. */
final class SlugGuard
{
    public static function check(string $slug): string
    {
        if (preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48})[a-z0-9]$/', $slug) !== 1 || str_contains($slug, '--')) {
            throw SlugNotAllowed::malformed($slug);
        }

        if (in_array($slug, (array) config('tenancy.reserved_slugs'), true)) {
            throw SlugNotAllowed::reserved($slug);
        }

        return $slug;
    }
}
