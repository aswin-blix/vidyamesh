<?php

namespace App\Platform\Search;

use App\Platform\Access\PermissionResolver;
use App\Platform\Modules\Ownership;
use App\Platform\Search\Contracts\SearchProvider;
use App\Platform\Tenancy\Tenancy;

/**
 * Search across the school (Ctrl+K, decision 99). Each module declares what it can find; the
 * engine asks only the sources this person may see and whose module is on, a few records each.
 * Records are found by each module's own query, under the school's row-level security.
 */
final class Search
{
    /** A module's sources are left out while the module is off (decision 80). */
    public const KIND = 'search_source';

    /** Fewer letters find too much to be useful. */
    public const MIN_LENGTH = 2;

    public const PER_SOURCE = 6;

    /** @var array<string, SearchSource> */
    private static array $sources = [];

    public function __construct(private readonly Tenancy $tenancy, private readonly PermissionResolver $permissions) {}

    public static function define(SearchSource $source): void
    {
        self::$sources[$source->key] = $source;
        Ownership::record(self::KIND, $source->key);
    }

    /** For tests that define a source of their own. */
    public static function forget(string $key): void
    {
        unset(self::$sources[$key]);
        Ownership::record(self::KIND, $key);
    }

    /**
     * The sources this person may search here, in order. None outside a school.
     *
     * @param  ?list<string>  $held  the person's permissions here, when already worked out (as /me has them)
     * @return list<SearchSource>
     */
    public function available(?array $held = null): array
    {
        if ($this->tenancy->current()?->isSchool() !== true) {
            return [];
        }
        $held ??= $this->permissions->permissions();
        $sources = array_filter(
            Ownership::only(self::KIND, self::$sources),
            fn (SearchSource $s) => array_intersect($s->permissions, $held) !== [],
        );
        usort($sources, fn (SearchSource $a, SearchSource $b) => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $sources;
    }

    /**
     * What each source finds, leaving out sources that find nothing.
     *
     * @return list<array{source: string, hits: list<array<string, mixed>>}>
     */
    public function run(string $term): array
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? $term);
        if (mb_strlen($term) < self::MIN_LENGTH) {
            return [];
        }
        $groups = [];
        foreach ($this->available() as $source) {
            /** @var SearchProvider $provider */
            $provider = app($source->provider);
            $hits = array_slice($provider->search($term, self::PER_SOURCE), 0, self::PER_SOURCE);
            if ($hits !== []) {
                $groups[] = ['source' => $source->key, 'hits' => array_map(fn (SearchHit $h) => $h->toArray(), $hits)];
            }
        }

        return $groups;
    }
}
