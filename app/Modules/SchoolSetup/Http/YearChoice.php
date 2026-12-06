<?php

namespace App\Modules\SchoolSetup\Http;

use App\Modules\SchoolSetup\Models\AcademicYear;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * The year a per-year list shows (`?year=`), else the current year, else the newest, with every
 * year for the screen to choose from (decision 86). Someone who may see sections or subjects but
 * not the academic years page can still choose a year.
 */
final class YearChoice
{
    /** @param  Collection<int, AcademicYear>  $years */
    private function __construct(public readonly Collection $years, public readonly ?AcademicYear $chosen) {}

    public static function from(Request $request): self
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $chosen = $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());

        return new self($years, $chosen);
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return [
            'year' => $this->chosen?->ulid,
            'years' => $this->years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'starts_on' => $y->starts_on->toDateString(), 'ends_on' => $y->ends_on->toDateString(), 'status' => $y->status->value, 'is_current' => $y->is_current])->all(),
        ];
    }
}
