<?php

namespace App\Platform\Search\Http;

use App\Platform\Search\Search;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The search box (decision 99): `GET /search?q=`, grouped by kind of record. */
class SearchController
{
    public function __invoke(Request $request, Search $search): JsonResponse
    {
        $term = mb_substr((string) $request->query('q', ''), 0, 100);

        return response()->json(['data' => $search->run($term)]);
    }
}
