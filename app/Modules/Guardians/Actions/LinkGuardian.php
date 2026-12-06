<?php

namespace App\Modules\Guardians\Actions;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A guardian's link to a student (decision 94): made, changed and ended. One primary contact per
 * student: the first guardian linked is it, and making another one the primary contact moves it.
 * A guardian under a custody restriction is never the primary contact nor allowed to collect.
 */
final class LinkGuardian
{
    /** @param  array<string, mixed>  $data  as LinkRequest validates it */
    public function link(Student $student, Guardian $guardian, array $data): GuardianLink
    {
        if (GuardianLink::query()->active()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists()) {
            throw ValidationException::withMessages(['guardian' => __('guardians.already_linked', ['guardian' => $guardian->full_name, 'student' => $student->full_name])]);
        }

        return DB::transaction(function () use ($student, $guardian, $data) {
            $fields = $this->fields($data);
            $hasPrimary = GuardianLink::query()->active()->where('student_id', $student->id)->where('is_primary_contact', true)->exists();
            if (! $hasPrimary && ! $fields['custody_restricted']) {
                $fields['is_primary_contact'] = true;
            }
            if ($fields['is_primary_contact']) {
                $this->clearPrimary($student->id, null);
            }

            return GuardianLink::query()->create(['student_id' => $student->id, 'guardian_id' => $guardian->id, ...$fields]);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(GuardianLink $link, array $data): GuardianLink
    {
        $this->assertActive($link);

        return DB::transaction(function () use ($link, $data) {
            $fields = $this->fields($data);
            if ($fields['is_primary_contact'] && ! $link->is_primary_contact) {
                $this->clearPrimary($link->student_id, $link->id);
            }
            $link->fill($fields)->save();

            return $link;
        });
    }

    /** Ends the link, for a reason. It stays, read-only, among the student's past guardians. */
    public function end(GuardianLink $link, string $reason, int $userId): GuardianLink
    {
        $this->assertActive($link);
        $link->forceFill(['ended_at' => now(), 'ended_reason' => $reason, 'ended_by' => $userId])->save();

        return $link;
    }

    private function assertActive(GuardianLink $link): void
    {
        if ($link->ended_at !== null) {
            throw ValidationException::withMessages(['link' => __('guardians.link_ended')]);
        }
    }

    private function clearPrimary(int $studentId, ?int $except): void
    {
        $others = GuardianLink::query()->active()->where('student_id', $studentId)->where('is_primary_contact', true)
            ->when($except !== null, fn ($q) => $q->whereKeyNot($except))->get();
        foreach ($others as $other) {
            $other->forceFill(['is_primary_contact' => false])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{relation: string, is_primary_contact: bool, is_fee_payer: bool, lives_with: bool, can_pickup: bool, custody_restricted: bool, restriction_note: ?string}
     */
    private function fields(array $data): array
    {
        $restricted = (bool) ($data['custody_restricted'] ?? false);

        return [
            'relation' => (string) $data['relation'],
            'is_primary_contact' => ! $restricted && (bool) ($data['is_primary_contact'] ?? false),
            'is_fee_payer' => (bool) ($data['is_fee_payer'] ?? false),
            'lives_with' => (bool) ($data['lives_with'] ?? true),
            'can_pickup' => ! $restricted && (bool) ($data['can_pickup'] ?? true),
            'custody_restricted' => $restricted,
            'restriction_note' => $restricted ? ($data['restriction_note'] ?? null) : null,
        ];
    }
}
