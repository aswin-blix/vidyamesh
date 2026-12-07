<?php

namespace App\Modules\Guardians\Support;

use App\Modules\Guardians\Actions\LinkGuardian;
use App\Modules\Guardians\Actions\SaveGuardian;
use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\Guardians\Enums\Relation;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Students\Models\Student;

/** Guardians' answer to StudentGuardians (decision 104). */
final class GuardiansForStudents implements StudentGuardians
{
    public function __construct(private readonly SaveGuardian $save, private readonly LinkGuardian $links) {}

    public function otherWithMobile(string $mobile, string $name): ?string
    {
        $number = MobileNumber::normalize($mobile);
        if ($number === null) {
            return null;
        }

        return Guardian::query()->where('mobile', $number)->get()
            ->first(fn (Guardian $g) => ! self::sameName($g->full_name, $name))?->full_name;
    }

    public function link(Student $student, array $guardian, string $relation): void
    {
        $number = MobileNumber::normalize($guardian['mobile'] ?? null);
        $found = $number === null ? null : Guardian::query()->where('mobile', $number)->get()
            ->first(fn (Guardian $g) => self::sameName($g->full_name, $guardian['full_name']));
        $found ??= $this->save->create([...$guardian, 'language' => 'en']);
        $this->links->link($student, $found, ['relation' => $relation, 'is_fee_payer' => $relation === 'father', 'lives_with' => true, 'can_pickup' => true]);
    }

    public function parentNames(Student $student): array
    {
        $parents = $this->parentsOf([$student->id])[$student->id] ?? ['father' => null, 'mother' => null, 'guardian' => null];

        return ['father' => $parents['father'], 'mother' => $parents['mother'], 'guardian' => $parents['guardian']];
    }

    public function parentsOf(array $studentIds): array
    {
        $parents = [];

        foreach (array_chunk($studentIds, 1000) as $chunk) {
            $byStudent = GuardianLink::query()->active()->with('guardian')->whereIn('student_id', $chunk)->get()->groupBy('student_id');
            foreach ($byStudent as $studentId => $links) {
                $links = $links->sortByDesc(fn (GuardianLink $link) => $link->is_primary_contact);
                $first = fn (array $relations) => $links->first(fn (GuardianLink $link) => in_array($link->relation, $relations, true))?->guardian;
                $father = $first([Relation::Father]);
                $mother = $first([Relation::Mother]);
                $guardian = $first([Relation::Guardian, Relation::Other]);
                $parents[(int) $studentId] = [
                    'father' => $father?->full_name, 'mother' => $mother?->full_name, 'guardian' => $guardian?->full_name,
                    'occupation' => ($father ?? $mother ?? $guardian)?->occupation,
                ];
            }
        }

        return $parents;
    }

    public function endAll(Student $student, string $reason, int $userId): void
    {
        foreach (GuardianLink::query()->active()->where('student_id', $student->id)->get() as $link) {
            $this->links->end($link, $reason, $userId);
        }
    }

    /** "R. Murugan", "R Murugan" and "r. murugan" are one name. */
    private static function sameName(string $a, string $b): bool
    {
        $plain = fn (string $s) => preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($s));

        return $plain($a) === $plain($b);
    }
}
