<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\ChangeAcademicYearStatus;
use App\Modules\SchoolSetup\Actions\SaveAcademicYear;
use App\Modules\SchoolSetup\Http\Requests\SaveAcademicYearRequest;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Term;
use Illuminate\Http\JsonResponse;

/** The school's academic years and their terms (decision 81), newest first. */
class AcademicYearController
{
    public function index(): JsonResponse
    {
        $years = AcademicYear::query()->with('terms')->orderByDesc('starts_on')->get();

        return response()->json([
            'data' => $years->map(fn (AcademicYear $y) => $this->year($y))->all(),
            'meta' => ['max_months' => SaveAcademicYear::MAX_MONTHS],
        ]);
    }

    public function store(SaveAcademicYearRequest $request, SaveAcademicYear $save): JsonResponse
    {
        return response()->json(['data' => $this->year($save->handle(null, $request->validated()))], 201);
    }

    public function update(SaveAcademicYearRequest $request, string $year, SaveAcademicYear $save): JsonResponse
    {
        return response()->json(['data' => $this->year($save->handle($this->find($year), $request->validated()))]);
    }

    public function activate(string $year, ChangeAcademicYearStatus $change): JsonResponse
    {
        return response()->json(['data' => $this->year($change->activate($this->find($year)))]);
    }

    public function makeCurrent(string $year, ChangeAcademicYearStatus $change): JsonResponse
    {
        return response()->json(['data' => $this->year($change->makeCurrent($this->find($year)))]);
    }

    public function close(string $year, ChangeAcademicYearStatus $change): JsonResponse
    {
        return response()->json(['data' => $this->year($change->close($this->find($year)))]);
    }

    private function find(string $ulid): AcademicYear
    {
        return AcademicYear::query()->with('terms')->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function year(AcademicYear $year): array
    {
        return [
            'id' => $year->ulid,
            'name' => $year->name,
            'starts_on' => $year->starts_on->toDateString(),
            'ends_on' => $year->ends_on->toDateString(),
            'status' => $year->status->value,
            'is_current' => $year->is_current,
            'terms' => $year->terms->map(fn (Term $t) => [
                'id' => $t->ulid,
                'name' => $t->name,
                'starts_on' => $t->starts_on->toDateString(),
                'ends_on' => $t->ends_on->toDateString(),
            ])->values()->all(),
        ];
    }
}
