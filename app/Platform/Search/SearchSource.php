<?php

namespace App\Platform\Search;

use App\Platform\Search\Contracts\SearchProvider;

/**
 * A kind of record the search box finds, declared by its module with Search::define()
 * (decision 99). Searched only for someone holding one of the permissions. Its name on the screen
 * is search.sources.<key> in en.js, ta.js and hi.js.
 */
final readonly class SearchSource
{
    /**
     * @param  list<string>  $permissions  any one of them
     * @param  class-string<SearchProvider>  $provider
     */
    public function __construct(
        public string $key,
        public array $permissions,
        public string $provider,
        public int $order = 50,
    ) {}
}
