<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\BatchKind;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\Subject;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Adds, changes, archives and brings back the batches of a year, and copies another year's
 * (decision 85). A name is unique in its year among batches not archived; a language or elective
 * batch names its subject. Nothing in a closed year changes.
 */
final class SaveBatches
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $sections) {}

    /** @param  array<string, mixed>  $data  validated by SaveBatchRequest */
    public function add(AcademicYear $year, array $data): Batch
    {
        $this->sections->assertOpen($year);
        $batch = new Batch(['academic_year_id' => $year->id, ...$this->attributes($data)]);
        $this->assertFree($batch);
        $this->guard(fn () => $batch->save());
        $batch->load(Batch::WITH);
        $this->audit->record('school.batch_added', $batch, null, array_filter($this->values($batch), fn ($v) => $v !== null), label: $this->label($batch));

        return $batch;
    }

    /** @param  array<string, mixed>  $data  validated by SaveBatchRequest */
    public function update(Batch $batch, array $data): Batch
    {
        $this->sections->assertOpen($batch->academicYear);
        if ($batch->isArchived()) {
            throw ValidationException::withMessages(['batch' => __('school_setup.structure.archived')]);
        }
        $old = $this->values($batch);
        $batch->fill($this->attributes($data));
        $this->assertFree($batch);
        $this->guard(fn () => $batch->save());
        $batch->load(Batch::WITH);

        $new = $this->values($batch);
        if ($changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)))) {
            $this->audit->record('school.batch_updated', $batch, array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $this->label($batch));
        }

        return $batch;
    }

    public function archive(Batch $batch): Batch
    {
        $this->sections->assertOpen($batch->academicYear);
        if (! $batch->isArchived()) {
            $batch->forceFill(['archived_at' => now()])->save();
            $this->audit->record('school.batch_archived', $batch, label: $this->label($batch));
        }

        return $batch;
    }

    public function restore(Batch $batch): Batch
    {
        $this->sections->assertOpen($batch->academicYear);
        if ($batch->isArchived()) {
            $this->assertFree($batch);
            $batch->forceFill(['archived_at' => null])->save();
            $this->audit->record('school.batch_restored', $batch, label: $this->label($batch));
        }

        return $batch;
    }

    /**
     * Another year's batches, without their members or teacher. A batch whose name the year
     * already uses, or whose subject is archived, is left out.
     *
     * @return array{added: int, skipped: int}
     */
    public function copy(AcademicYear $into, AcademicYear $from): array
    {
        $this->sections->assertOpen($into);
        if ($into->is($from)) {
            throw ValidationException::withMessages(['from' => __('school_setup.sections.copy_same_year')]);
        }
        $counts = ['added' => 0, 'skipped' => 0];
        $sources = Batch::query()->active()->with(Batch::WITH)->where('academic_year_id', $from->id)->get();

        DB::transaction(function () use ($sources, $into, &$counts) {
            foreach ($sources as $source) {
                $copy = new Batch(['academic_year_id' => $into->id, 'name' => $source->name, 'kind' => $source->kind, 'subject_id' => $source->subject_id]);
                if ($source->subject?->isArchived()) {
                    $counts['skipped']++;

                    continue;
                }
                try {
                    $this->assertFree($copy);
                } catch (ValidationException) {
                    $counts['skipped']++;

                    continue;
                }
                $copy->save();
                $counts['added']++;
            }
        });
        $this->audit->record('school.batches_copied', $into, null, ['from' => $from->name, ...$counts], label: $into->name);

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $kind = BatchKind::from((string) $data['kind']);
        $subject = null;
        if (! empty($data['subject_id'])) {
            $subject = Subject::query()->active()->where('ulid', (string) $data['subject_id'])->value('id')
                ?? throw ValidationException::withMessages(['subject_id' => __('school_setup.sections.unknown')]);
        }
        if ($subject === null && $kind->needsSubject()) {
            throw ValidationException::withMessages(['subject_id' => __('school_setup.batches.subject_needed')]);
        }

        return ['name' => (string) $data['name'], 'kind' => $kind, 'subject_id' => $subject];
    }

    private function assertFree(Batch $batch): void
    {
        $taken = Batch::query()->active()->where('academic_year_id', $batch->academic_year_id)
            ->when($batch->exists, fn ($q) => $q->whereKeyNot($batch->id))->get()
            ->contains(fn (Batch $o) => mb_strtolower($o->name) === mb_strtolower($batch->name));
        if ($taken) {
            throw ValidationException::withMessages(['name' => __('school_setup.batches.name_taken', ['name' => $batch->name])]);
        }
    }

    private function label(Batch $batch): string
    {
        return __('school_setup.sections.label', ['section' => $batch->name, 'year' => $batch->academicYear->name]);
    }

    /** @return array<string, string|null> */
    private function values(Batch $batch): array
    {
        $batch->loadMissing(Batch::WITH);

        return ['name' => $batch->name, 'kind' => $batch->kind->value, 'subject' => $batch->subject?->name];
    }

    private function guard(callable $save): void
    {
        try {
            $save();
        } catch (PDOException $e) {
            throw str_contains($e->getMessage(), 'batches_name_unique')
                ? ValidationException::withMessages(['name' => __('school_setup.sections.name_taken_now')])
                : $e;
        }
    }
}
