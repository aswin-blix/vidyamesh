<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\SaveBatches;
use App\Modules\SchoolSetup\Http\Requests\CopySectionsRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveBatchRequest;
use App\Modules\SchoolSetup\Http\YearChoice;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The batches of each academic year (decision 85), by name; archived ones are listed too, marked. */
class BatchController
{
    public function index(Request $request): JsonResponse
    {
        $choice = YearChoice::from($request);
        $batches = $choice->chosen === null ? collect() : Batch::query()->with(Batch::WITH)->where('academic_year_id', $choice->chosen->id)->get()
            ->sortBy(fn (Batch $b) => $b->name, SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json(['data' => $batches->map(fn (Batch $b) => $this->batch($b))->all(), 'meta' => $choice->meta()]);
    }

    public function store(SaveBatchRequest $request, string $year, SaveBatches $save): JsonResponse
    {
        return response()->json(['data' => $this->batch($save->add($this->year($year), $request->validated()))], 201);
    }

    public function update(SaveBatchRequest $request, string $batch, SaveBatches $save): JsonResponse
    {
        return response()->json(['data' => $this->batch($save->update($this->find($batch), $request->validated()))]);
    }

    public function archive(string $batch, SaveBatches $save): JsonResponse
    {
        return response()->json(['data' => $this->batch($save->archive($this->find($batch)))]);
    }

    public function restore(string $batch, SaveBatches $save): JsonResponse
    {
        return response()->json(['data' => $this->batch($save->restore($this->find($batch)))]);
    }

    public function copy(CopySectionsRequest $request, string $year, SaveBatches $save): JsonResponse
    {
        return response()->json(['data' => $save->copy($this->year($year), $this->year((string) $request->validated('from')))]);
    }

    private function year(string $ulid): AcademicYear
    {
        return AcademicYear::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function find(string $ulid): Batch
    {
        return Batch::query()->with(Batch::WITH)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function batch(Batch $batch): array
    {
        return [
            'id' => $batch->ulid,
            'name' => $batch->name,
            'kind' => $batch->kind->value,
            'subject' => $batch->subject === null ? null : ['id' => $batch->subject->ulid, 'name' => $batch->subject->name, 'archived' => $batch->subject->isArchived()],
            'archived' => $batch->isArchived(),
        ];
    }
}
