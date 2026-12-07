<?php

namespace App\Modules\Guardians\Search;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Platform\Search\Contracts\SearchProvider;
use App\Platform\Search\SearchHit;

/**
 * Guardians for the search box (decision 99): those with a child at this school, by name, name
 * in the regional language, or mobile number (five digits or more find part of a number). Shown
 * with their number and their children here.
 */
final class GuardianSearch implements SearchProvider
{
    public function search(string $term, int $limit): array
    {
        $escaped = addcslashes($term, '%_\\');
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        // A number typed with the country code or a leading zero still finds it.
        $digits = strlen($digits) > 10 ? substr($digits, -10) : $digits;

        $found = Guardian::query()
            ->whereHas('links', fn ($q) => $q->whereNull('ended_at'))
            ->where(function ($q) use ($escaped, $digits) {
                $q->whereLike('full_name', "%{$escaped}%")->orWhereLike('name_local', "%{$escaped}%");
                if (strlen($digits) >= 5) {
                    $q->orWhereLike('mobile', "%{$digits}%")->orWhereLike('alt_mobile', "%{$digits}%");
                }
            })
            ->with(['links' => fn ($q) => $q->whereNull('ended_at')->with('student')])
            ->orderBy('full_name')->limit($limit)->get();

        return array_values($found->map(fn (Guardian $g) => new SearchHit(
            $g->ulid,
            $g->full_name,
            implode(' · ', array_filter([
                self::shown($g->mobile),
                $g->links->map(fn (GuardianLink $l) => $l->student->full_name)->unique()->implode(', '),
            ])),
            'guardian',
            ['id' => $g->ulid],
        ))->all());
    }

    /** +91 98400 12345 */
    private static function shown(?string $mobile): ?string
    {
        return $mobile === null ? null : substr($mobile, 0, 3).' '.substr($mobile, 3, 5).' '.substr($mobile, 8);
    }
}
