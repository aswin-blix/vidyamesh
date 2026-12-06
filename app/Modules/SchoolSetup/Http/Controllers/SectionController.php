<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\ArchiveSection;
use App\Modules\SchoolSetup\Actions\CopySections;
use App\Modules\SchoolSetup\Actions\SaveSections;
use App\Modules\SchoolSetup\Http\Requests\AddSectionsRequest;
use App\Modules\SchoolSetup\Http\Requests\CopySectionsRequest;
use App\Modules\SchoolSetup\Http\Requests\UpdateSectionRequest;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Structure\Mediums;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The sections of each academic year (decision 85), in class order, then stream and name.
 * Archived sections are listed too, marked, so they can be brought back.
 */
class SectionController
{
    /**
     * The sections of the year asked for (`?year=`), else of the current year, else of the newest.
     * The years come with them, so someone who sees sections can choose a year without seeing
     * the academic years page.
     */
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $chosen = $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
        $sections = $chosen === null ? collect() : Section::query()->with(Section::WITH)->where('academic_year_id', $chosen->id)->get()
            ->sortBy([
                fn (Section $a, Section $b) => $a->schoolClass->level <=> $b->schoolClass->level,
                fn (Section $a, Section $b) => strnatcasecmp($a->schoolClass->name, $b->schoolClass->name),
                fn (Section $a, Section $b) => strnatcasecmp((string) $a->stream?->name, (string) $b->stream?->name),
                fn (Section $a, Section $b) => strnatcasecmp($a->name, $b->name),
            ])->values();

        return response()->json([
            'data' => $sections->map(fn (Section $s) => $this->section($s))->all(),
            'meta' => [
                'year' => $chosen?->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'status' => $y->status->value, 'is_current' => $y->is_current])->all(),
                'mediums' => Mediums::CODES,
            ],
        ]);
    }

    public function store(AddSectionsRequest $request, string $year, SaveSections $save): JsonResponse
    {
        $added = $save->add($this->year($year), $request->validated());

        return response()->json(['data' => array_map(fn (Section $s) => $this->section($s), $added)], 201);
    }

    public function update(UpdateSectionRequest $request, string $section, SaveSections $save): JsonResponse
    {
        return response()->json(['data' => $this->section($save->update($this->find($section), $request->validated()))]);
    }

    public function archive(string $section, ArchiveSection $archive): JsonResponse
    {
        return response()->json(['data' => $this->section($archive->archive($this->find($section)))]);
    }

    public function restore(string $section, ArchiveSection $archive): JsonResponse
    {
        return response()->json(['data' => $this->section($archive->restore($this->find($section)))]);
    }

    public function copy(CopySectionsRequest $request, string $year, CopySections $copy): JsonResponse
    {
        return response()->json(['data' => $copy->handle($this->year($year), $this->year((string) $request->validated('from')))]);
    }

    private function year(string $ulid): AcademicYear
    {
        return AcademicYear::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function find(string $ulid): Section
    {
        return Section::query()->with(Section::WITH)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function section(Section $section): array
    {
        $ref = fn ($model) => $model === null ? null : ['id' => $model->ulid, 'name' => $model->name, 'archived' => $model->isArchived()];

        return [
            'id' => $section->ulid,
            'name' => $section->name,
            'label' => $section->label(),
            'class' => $ref($section->schoolClass),
            'stream' => $ref($section->stream),
            'shift' => $ref($section->shift),
            'medium' => $section->medium,
            'capacity' => $section->capacity,
            'room' => $ref($section->room),
            'archived' => $section->isArchived(),
        ];
    }
}
