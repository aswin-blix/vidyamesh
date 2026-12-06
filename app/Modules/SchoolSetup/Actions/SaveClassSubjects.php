<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\SchoolSetup\Models\Subject;
use App\Platform\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sets the subjects a class (or one stream of a senior class) takes in a year, as a whole list
 * in the order given (decision 85). A subject left out is archived on the class, not deleted;
 * added again, it comes back. Subjects sharing an elective group are a choice, so a group needs
 * two subjects at least. A subject the whole class takes is not listed again for a stream.
 */
final class SaveClassSubjects
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $sections) {}

    /**
     * @param  array<string, mixed>  $data  validated by SaveClassSubjectsRequest
     * @return Collection<int, ClassSubject> the class's subjects now, in order
     */
    public function handle(AcademicYear $year, array $data): Collection
    {
        $this->sections->assertOpen($year);
        $class = SchoolClass::query()->active()->where('ulid', (string) $data['school_class_id'])->first()
            ?? throw ValidationException::withMessages(['school_class_id' => __('school_setup.sections.unknown')]);
        $stream = null;
        if (! empty($data['stream_id'])) {
            $stream = Stream::query()->active()->where('ulid', (string) $data['stream_id'])->first()
                ?? throw ValidationException::withMessages(['stream_id' => __('school_setup.sections.unknown')]);
            if ($class->stage !== ClassStage::SeniorSecondary) {
                throw ValidationException::withMessages(['stream_id' => __('school_setup.sections.stream_senior_only')]);
            }
        }

        $wanted = $this->wanted($year, $class, $stream, array_values((array) $data['subjects']));
        $rows = ClassSubject::query()->with('subject')->where(['academic_year_id' => $year->id, 'school_class_id' => $class->id, 'stream_id' => $stream?->id])->get();
        $before = $this->describe($rows->filter(fn (ClassSubject $r) => ! $r->isArchived()));

        DB::transaction(function () use ($wanted, $rows, $year, $class, $stream) {
            foreach ($wanted as $order => $item) {
                $row = $rows->firstWhere('subject_id', $item['subject']->id)
                    ?? new ClassSubject(['academic_year_id' => $year->id, 'school_class_id' => $class->id, 'stream_id' => $stream?->id, 'subject_id' => $item['subject']->id]);
                $row->forceFill(['elective_group' => $item['group'], 'periods_per_week' => $item['periods'], 'sort_order' => $order, 'archived_at' => null])->save();
            }
            $kept = array_map(fn (array $i) => $i['subject']->id, $wanted);
            $rows->filter(fn (ClassSubject $r) => ! $r->isArchived() && ! in_array($r->subject_id, $kept, true))
                ->each(fn (ClassSubject $r) => $r->forceFill(['archived_at' => now()])->save());
        });

        $now = ClassSubject::query()->active()->with(ClassSubject::WITH)
            ->where(['academic_year_id' => $year->id, 'school_class_id' => $class->id, 'stream_id' => $stream?->id])->orderBy('sort_order')->get();
        $after = $this->describe($now);
        if ($after !== $before) {
            $label = __('school_setup.subjects.label', ['class' => trim("{$class->name} {$stream?->name}"), 'year' => $year->name]);
            $this->audit->record('school.class_subjects_updated', $class, ['subjects' => $before], ['subjects' => $after], label: $label);
        }

        return $now;
    }

    /**
     * @param  list<mixed>  $items
     * @return list<array{subject: Subject, group: ?string, periods: ?int}>
     */
    private function wanted(AcademicYear $year, SchoolClass $class, ?Stream $stream, array $items): array
    {
        $subjects = Subject::query()->active()->get()->keyBy('ulid');
        // A subject is either the whole class's or a stream's, not both.
        $other = ClassSubject::query()->active()->with('subject')->where(['academic_year_id' => $year->id, 'school_class_id' => $class->id])
            ->when($stream === null, fn ($q) => $q->whereNotNull('stream_id'), fn ($q) => $q->whereNull('stream_id'))->get();

        $wanted = [];
        $groups = [];
        foreach ($items as $i => $item) {
            $item = (array) $item;
            $subject = $subjects->get((string) ($item['subject_id'] ?? ''))
                ?? throw ValidationException::withMessages(["subjects.{$i}.subject_id" => __('school_setup.sections.unknown')]);
            if (($clash = $other->firstWhere('subject_id', $subject->id)) !== null) {
                throw ValidationException::withMessages(["subjects.{$i}.subject_id" => __($stream === null ? 'school_setup.subjects.in_a_stream' : 'school_setup.subjects.whole_class', ['subject' => $subject->name])]);
            }
            $group = isset($item['elective_group']) && trim((string) $item['elective_group']) !== '' ? trim((string) $item['elective_group']) : null;
            if ($group !== null) {
                // The first spelling of a group stands for the others: "Second language" and "second language" are one.
                $key = mb_strtolower($group);
                $group = $groups[$key]['name'] ?? $group;
                $groups[$key] = ['name' => $group, 'count' => ($groups[$key]['count'] ?? 0) + 1, 'index' => $i];
            }
            $wanted[] = ['subject' => $subject, 'group' => $group, 'periods' => isset($item['periods_per_week']) ? (int) $item['periods_per_week'] : null];
        }

        foreach ($groups as $group) {
            if ($group['count'] < 2) {
                throw ValidationException::withMessages(["subjects.{$group['index']}.elective_group" => __('school_setup.subjects.group_too_small', ['group' => $group['name']])]);
            }
        }

        return $wanted;
    }

    /** @param  \Illuminate\Support\Collection<int, ClassSubject>  $rows */
    private function describe(\Illuminate\Support\Collection $rows): string
    {
        return $rows->sortBy('sort_order')
            ->map(fn (ClassSubject $r) => $r->subject->name.($r->elective_group !== null ? " ({$r->elective_group})" : ''))
            ->implode('; ');
    }
}
