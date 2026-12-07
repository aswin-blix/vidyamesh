<?php

namespace App\Modules\Staff\Search;

use App\Modules\Staff\Models\Staff;
use App\Platform\Search\Contracts\SearchProvider;
use App\Platform\Search\SearchHit;

/**
 * Working staff for the search box (decision 100): by name, name in the regional language,
 * employee number, or part of the mobile number. Shown with designation and department.
 */
final class StaffSearch implements SearchProvider
{
    public function search(string $term, int $limit): array
    {
        $escaped = addcslashes($term, '%_\\');
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        $lower = mb_strtolower($term);

        $found = Staff::query()->working()
            ->where(fn ($q) => $q->whereLike('full_name', "%{$escaped}%")->orWhereLike('name_local', "%{$escaped}%")
                ->orWhereLike('employee_code', "{$escaped}%")
                ->when(strlen($digits) >= 5, fn ($q) => $q->orWhereLike('mobile', "%{$digits}%")))
            ->with(['designation', 'department'])->orderBy('full_name')->limit(40)->get();

        return array_values($found
            ->sortBy(fn (Staff $s) => [mb_strtolower($s->employee_code) === $lower ? 0 : (str_starts_with(mb_strtolower($s->full_name), $lower) ? 1 : 2), mb_strtolower($s->full_name)])
            ->take($limit)
            ->map(fn (Staff $s) => new SearchHit($s->ulid, $s->full_name, implode(' · ', array_filter([$s->designation?->name, $s->department?->name])), 'staff-member', ['id' => $s->ulid]))
            ->all());
    }
}
