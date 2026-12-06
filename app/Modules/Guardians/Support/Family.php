<?php

namespace App\Modules\Guardians\Support;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Guardians\Models\PickupPerson;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Files\FileStorage;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Database\Eloquent\Collection;

/**
 * A family as this school sees it (decision 94), read from the links and never stored: a student's
 * guardians and the brothers and sisters who share one of them; a guardian's children here and
 * their other guardians.
 */
final class Family
{
    public function __construct(private readonly UserDirectory $users, private readonly FileStorage $files) {}

    /** @return array<string, mixed> */
    public function ofStudent(Student $student): array
    {
        $links = GuardianLink::query()->with('guardian')->where('student_id', $student->id)->get();
        $active = $links->whereNull('ended_at');
        $siblingLinks = GuardianLink::query()->active()->with('student.enrollments.academicYear', 'student.enrollments.section.schoolClass', 'student.enrollments.section.stream')
            ->whereIn('guardian_id', $active->pluck('guardian_id')->all())->where('student_id', '<>', $student->id)->get();
        $siblings = $siblingLinks->unique('student_id')->map(fn (GuardianLink $l) => $l->student)
            ->sortBy(fn (Student $s) => $s->date_of_birth->toDateString())->values();

        return [
            'student' => ['id' => $student->ulid, 'name' => $student->full_name],
            'guardians' => $this->sorted($active)->map(fn (GuardianLink $l) => [...$this->link($l), 'guardian' => $this->guardian($l->guardian)])->all(),
            'past' => $this->past($links->whereNotNull('ended_at')),
            'pickup' => $this->pickup($student),
            'siblings' => $siblings->map(fn (Student $s) => [...$this->child($s), 'through' => $siblingLinks->where('student_id', $s->id)->map(fn (GuardianLink $l) => $l->guardian->full_name)->unique()->values()->all()])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function ofGuardian(Guardian $guardian): array
    {
        $links = GuardianLink::query()->with('student.enrollments.academicYear', 'student.enrollments.section.schoolClass', 'student.enrollments.section.stream')
            ->where('guardian_id', $guardian->id)->get();
        $active = $links->whereNull('ended_at');
        $others = GuardianLink::query()->active()->with('guardian')
            ->whereIn('student_id', $active->pluck('student_id')->all())->where('guardian_id', '<>', $guardian->id)->get();

        return [
            'guardian' => $this->guardian($guardian),
            'children' => $active->sortBy(fn (GuardianLink $l) => $l->student->date_of_birth->toDateString())->values()
                ->map(fn (GuardianLink $l) => [...$this->link($l), 'student' => $this->child($l->student)])->all(),
            'others' => $others->unique('guardian_id')->map(fn (GuardianLink $first) => [
                ...$this->guardian($first->guardian),
                'of' => $others->where('guardian_id', $first->guardian_id)->map(fn (GuardianLink $l) => ['student' => $active->firstWhere('student_id', $l->student_id)?->student->full_name, 'relation' => $l->relation->value])->values()->all(),
            ])->values()->all(),
            'past' => $this->past($links->whereNotNull('ended_at'), withStudent: true),
        ];
    }

    /** @return array<string, mixed> */
    public function guardian(Guardian $g): array
    {
        return [
            'id' => $g->ulid, 'full_name' => $g->full_name, 'name_local' => $g->name_local, 'mobile' => $g->mobile, 'alt_mobile' => $g->alt_mobile,
            'email' => $g->email, 'occupation' => $g->occupation, 'education' => $g->education, 'income_band' => $g->income_band?->value,
            'language' => $g->language->value, 'address' => $g->address,
        ];
    }

    /** @return array<string, mixed> a student with their class and section of the latest year */
    public function child(Student $s): array
    {
        $latest = $s->enrollments->sortByDesc(fn (StudentEnrollment $e) => $e->academicYear->starts_on->toDateString())->first();

        return ['id' => $s->ulid, 'name' => $s->full_name, 'admission_no' => $s->admission_no, 'section' => $latest?->placement(), 'year' => $latest?->academicYear->name];
    }

    /**
     * The student's pickup persons: those who may collect them now first, then expired and removed ones.
     *
     * @return list<array<string, mixed>>
     */
    private function pickup(Student $student): array
    {
        $people = PickupPerson::query()->with('photo')->where('student_id', $student->id)->get()
            ->sortBy(fn (PickupPerson $p) => [$p->isCurrent() ? 0 : 1, $p->removed_at !== null ? 1 : 0, mb_strtolower($p->name)])->values();

        return array_values($people->map(fn (PickupPerson $p) => [
            'id' => $p->ulid, 'name' => $p->name, 'relation' => $p->relation, 'mobile' => $p->mobile,
            'valid_until' => $p->valid_until?->toDateString(), 'current' => $p->isCurrent(),
            'removed_on' => $p->removed_at?->setTimezone('Asia/Kolkata')->toDateString(), 'removed_reason' => $p->removed_reason,
            'photo' => $p->photo === null ? null : [
                'id' => $p->photo->ulid,
                'url' => $p->photo->isScannedClean() ? $this->files->downloadUrl($p->photo, thumbnail: $p->photo->thumbnail_path !== null)['url'] : null,
            ],
        ])->all());
    }

    /** @return array<string, mixed> */
    private function link(GuardianLink $l): array
    {
        return [
            'id' => $l->ulid, 'relation' => $l->relation->value, 'is_primary_contact' => $l->is_primary_contact, 'is_fee_payer' => $l->is_fee_payer,
            'lives_with' => $l->lives_with, 'can_pickup' => $l->can_pickup, 'custody_restricted' => $l->custody_restricted, 'restriction_note' => $l->restriction_note,
        ];
    }

    /**
     * Primary contact first, then father, mother, guardian, other.
     *
     * @param  Collection<int, GuardianLink>  $links
     * @return Collection<int, GuardianLink>
     */
    private function sorted(Collection $links): Collection
    {
        $order = ['father' => 1, 'mother' => 2, 'guardian' => 3, 'other' => 4];

        return $links->sortBy(fn (GuardianLink $l) => [$l->is_primary_contact ? 0 : 1, $order[$l->relation->value], $l->id])->values();
    }

    /**
     * @param  Collection<int, GuardianLink>  $ended
     * @return list<array<string, mixed>>
     */
    private function past(Collection $ended, bool $withStudent = false): array
    {
        $names = $this->users->names(array_values(array_unique(array_map('intval', array_filter($ended->pluck('ended_by')->all())))));

        return array_values($ended->sortByDesc('ended_at')->map(fn (GuardianLink $l) => [
            'id' => $l->ulid,
            'relation' => $l->relation->value,
            'name' => $withStudent ? $l->student->full_name : $l->guardian->full_name,
            'ended_on' => $l->ended_at?->setTimezone('Asia/Kolkata')->toDateString(),
            'reason' => $l->ended_reason,
            'by' => $l->ended_by === null ? null : ($names[$l->ended_by] ?? null),
        ])->all());
    }
}
