<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Room;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Shift;
use App\Modules\SchoolSetup\Models\Stream;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Adds sections to a year, several names at once, and changes one (decision 85). A section
 * keeps its year and class. Streams are for the senior classes; a section's name is unique in
 * its class and stream; a room holds one section per shift. Nothing in a closed year changes.
 */
final class SaveSections
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data  validated by AddSectionsRequest
     * @return list<Section>
     */
    public function add(AcademicYear $year, array $data): array
    {
        $this->assertOpen($year);
        $class = SchoolClass::query()->active()->where('ulid', (string) $data['school_class_id'])->first()
            ?? throw ValidationException::withMessages(['school_class_id' => __('school_setup.sections.unknown')]);
        $names = array_values(array_map('strval', (array) $data['names']));
        if (count($names) > 1 && ! empty($data['room_id'])) {
            throw ValidationException::withMessages(['room_id' => __('school_setup.sections.room_one_at_a_time')]);
        }
        $attributes = $this->attributes($class, $data);

        $added = [];
        $this->guard(function () use ($year, $class, $names, $attributes, &$added) {
            DB::transaction(function () use ($year, $class, $names, $attributes, &$added) {
                foreach ($names as $index => $name) {
                    $section = new Section(['academic_year_id' => $year->id, 'school_class_id' => $class->id, 'name' => $name, ...$attributes]);
                    $this->assertFree($section, count($names) > 1 ? "names.{$index}" : 'names.0');
                    $section->save();
                    $added[] = $section->load(Section::WITH);
                }
            });
        });

        foreach ($added as $section) {
            $this->audit->record('school.section_added', $section, null, array_filter($this->values($section), fn ($v) => $v !== null), label: $this->label($section));
        }

        return $added;
    }

    /**
     * @param  array<string, mixed>  $data  validated by UpdateSectionRequest
     */
    public function update(Section $section, array $data): Section
    {
        $this->assertOpen($section->academicYear);
        if ($section->isArchived()) {
            throw ValidationException::withMessages(['section' => __('school_setup.structure.archived')]);
        }

        $old = $this->values($section);
        $section->fill(['name' => (string) $data['name'], ...$this->attributes($section->schoolClass, $data)]);
        $this->assertFree($section, 'name');
        $this->guard(fn () => $section->save());
        $section->load(Section::WITH);

        $new = $this->values($section);
        if ($changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old)))) {
            $this->audit->record('school.section_updated', $section,
                array_intersect_key($old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $this->label($section));
        }

        return $section;
    }

    public function assertOpen(AcademicYear $year): void
    {
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['year' => __('school_setup.year_closed')]);
        }
    }

    /** The name is free in its class and stream, and the room in its shift, among sections not archived. */
    public function assertFree(Section $section, string $nameField = 'name'): void
    {
        $others = Section::query()->active()->where('academic_year_id', $section->academic_year_id)
            ->when($section->exists, fn ($q) => $q->whereKeyNot($section->id))->get();

        $sameName = $others->first(fn (Section $o) => $o->school_class_id === $section->school_class_id
            && $o->stream_id === $section->stream_id && mb_strtolower($o->name) === mb_strtolower($section->name));
        if ($sameName !== null) {
            throw ValidationException::withMessages([$nameField => __('school_setup.sections.name_taken', ['section' => $sameName->load(Section::WITH)->label()])]);
        }

        if ($section->room_id !== null) {
            $sameRoom = $others->first(fn (Section $o) => $o->room_id === $section->room_id && $o->shift_id === $section->shift_id);
            if ($sameRoom !== null) {
                throw ValidationException::withMessages(['room_id' => __('school_setup.sections.room_taken', ['section' => $sameRoom->load(Section::WITH)->label()])]);
            }
        }
    }

    /** "Class 6 A of 2026-27" for the audit log. */
    public function label(Section $section): string
    {
        return __('school_setup.sections.label', ['section' => $section->label(), 'year' => $section->academicYear->name]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(SchoolClass $class, array $data): array
    {
        $find = function (string $model, string $field) use ($data): ?int {
            if (empty($data[$field])) {
                return null;
            }
            /** @var class-string<Stream|Shift|Room> $model */
            $found = $model::query()->active()->where('ulid', (string) $data[$field])->value('id');

            return $found === null ? throw ValidationException::withMessages([$field => __('school_setup.sections.unknown')]) : (int) $found;
        };

        $stream = $find(Stream::class, 'stream_id');
        if ($stream !== null && $class->stage !== ClassStage::SeniorSecondary) {
            throw ValidationException::withMessages(['stream_id' => __('school_setup.sections.stream_senior_only')]);
        }

        return [
            'stream_id' => $stream,
            'shift_id' => $find(Shift::class, 'shift_id'),
            'medium' => (string) $data['medium'],
            'capacity' => isset($data['capacity']) ? (int) $data['capacity'] : null,
            'room_id' => $find(Room::class, 'room_id'),
        ];
    }

    /** @return array<string, string|int|null> */
    private function values(Section $section): array
    {
        $section->loadMissing(Section::WITH);

        return [
            'name' => $section->name,
            'stream' => $section->stream?->name,
            'shift' => $section->shift?->name,
            'medium' => $section->medium,
            'capacity' => $section->capacity,
            'room' => $section->room?->name,
        ];
    }

    /** Someone else saved the same section or room in the same moment: the database had the last word. */
    private function guard(callable $save): void
    {
        try {
            $save();
        } catch (PDOException $e) {
            throw match (true) {
                str_contains($e->getMessage(), 'sections_name_unique') => ValidationException::withMessages(['name' => __('school_setup.sections.name_taken_now')]),
                str_contains($e->getMessage(), 'sections_room_unique') => ValidationException::withMessages(['room_id' => __('school_setup.sections.room_taken_now')]),
                default => $e,
            };
        }
    }
}
