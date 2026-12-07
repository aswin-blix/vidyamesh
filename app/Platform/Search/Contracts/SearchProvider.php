<?php

namespace App\Platform\Search\Contracts;

use App\Platform\Search\SearchHit;

/** A module's answer to "find this" for one kind of record (decision 99). Runs in the school's context. */
interface SearchProvider
{
    /**
     * At most $limit records matching the words typed, best first.
     *
     * @return list<SearchHit>
     */
    public function search(string $term, int $limit): array;
}
