<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Actions\SaveConcessionType;
use App\Modules\Fees\Http\Requests\SaveConcessionTypeRequest;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\SchoolSetup\Models\AcademicYear;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fees → Concessions (decision 114): the year's concessions and where each stands, and the kinds
 * of concession the school gives. A concession is asked for on the student's fees page.
 */
class ConcessionController
{
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('ulid', (string) $request->query('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();
        $concessions = $year === null ? collect() : StudentConcession::query()
            ->with(['type', 'head', 'enrollment.student', 'enrollment.section.schoolClass', 'enrollment.section.stream'])
            ->whereHas('enrollment', fn ($q) => $q->where('academic_year_id', $year->id))
            ->orderByDesc('id')->get();

        return response()->json([
            'data' => $concessions->map(fn (StudentConcession $c) => self::concession($c) + [
                'enrollment' => $c->enrollment->ulid,
                'student' => ['name' => $c->enrollment->student->full_name, 'admission_no' => $c->enrollment->student->admission_no],
                'section' => $c->enrollment->section->label(),
            ])->values()->all(),
            'meta' => [
                'year' => $year?->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed()])->values()->all(),
                ...$this->types(),
            ],
        ]);
    }

    public function storeType(SaveConcessionTypeRequest $request, SaveConcessionType $save): JsonResponse
    {
        /** @var array{name: string, kind: string, default_mode?: ?string, default_value?: ?string} $input */
        $input = $request->validated();
        $save->save(null, $input);

        return response()->json(['data' => $this->types()], 201);
    }

    public function updateType(SaveConcessionTypeRequest $request, string $type, SaveConcessionType $save): JsonResponse
    {
        /** @var array{name: string, kind: string, default_mode?: ?string, default_value?: ?string} $input */
        $input = $request->validated();
        $save->save($this->type($type), $input);

        return response()->json(['data' => $this->types()]);
    }

    public function addUsualTypes(Request $request, SaveConcessionType $save): JsonResponse
    {
        $keys = array_values(array_filter((array) $request->input('keys', []), 'is_string'));

        $added = $save->addUsual($keys);

        return response()->json(['data' => $this->types(), 'added' => $added]);
    }

    public function archiveType(string $type, SaveConcessionType $save): JsonResponse
    {
        $save->archive($this->type($type));

        return response()->json(['data' => $this->types()]);
    }

    public function restoreType(string $type, SaveConcessionType $save): JsonResponse
    {
        $save->restore($this->type($type));

        return response()->json(['data' => $this->types()]);
    }

    /**
     * A concession as the screens show it.
     *
     * @return array<string, mixed>
     */
    public static function concession(StudentConcession $c): array
    {
        return [
            'id' => $c->ulid,
            'type' => ['id' => $c->type->ulid, 'name' => $c->type->name, 'kind' => $c->type->kind->value],
            'head' => $c->head === null ? null : ['id' => $c->head->ulid, 'name' => $c->head->name],
            'mode' => $c->mode->value,
            'value' => (string) $c->value,
            'valid_from' => $c->valid_from->toDateString(),
            'valid_to' => $c->valid_to->toDateString(),
            'reason' => $c->reason,
            'status' => $c->status->value,
            'ended_on' => $c->ended_on?->toDateString(),
            'end_reason' => $c->end_reason,
        ];
    }

    /** @return array{types: array<int, array<string, mixed>>, usual: array<int, array<string, mixed>>} */
    private function types(): array
    {
        $types = ConcessionType::query()->get()
            ->sortBy([fn (ConcessionType $a, ConcessionType $b) => [$a->archived_at !== null, $a->name] <=> [$b->archived_at !== null, $b->name]])->values();
        $names = $types->whereNull('archived_at')->map(fn (ConcessionType $t) => mb_strtolower($t->name))->all();

        return [
            'types' => $types->map(fn (ConcessionType $t) => [
                'id' => $t->ulid, 'name' => $t->name, 'kind' => $t->kind->value, 'default_mode' => $t->default_mode?->value,
                'default_value' => $t->default_value === null ? null : (string) $t->default_value, 'archived' => $t->archived_at !== null,
            ])->values()->all(),
            'usual' => collect(SaveConcessionType::USUAL)->map(fn (array $u, string $key) => [
                'key' => $key, 'name' => $u[0], 'kind' => $u[1]->value, 'default_mode' => $u[2]?->value, 'default_value' => $u[3],
                'exists' => in_array(mb_strtolower($u[0]), $names, true),
            ])->values()->all(),
        ];
    }

    private function type(string $ulid): ConcessionType
    {
        return ConcessionType::query()->where('ulid', $ulid)->firstOrFail();
    }
}
