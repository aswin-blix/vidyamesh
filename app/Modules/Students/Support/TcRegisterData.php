<?php

namespace App\Modules\Students\Support;

use App\Modules\Students\Enums\TcStatus;
use App\Modules\Students\Models\TransferCertificate;
use App\Platform\Documents\DataField;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the printed TC register lists (decision 109): every TC issued in the period by number,
 * with the student, the class left and the reason as printed on the TC, and those cancelled since
 * with when and why. A cancelled TC keeps its line and its number. Words are in the register's language.
 */
final class TcRegisterData
{
    /**
     * The merge fields, for the template editor, with samples.
     *
     * @return list<DataField>
     */
    public static function fields(): array
    {
        $f = fn (string $path, string|int|array|null $sample) => new DataField($path, "students.registers.fields.{$path}", $sample);
        $entry = [
            'tc_no' => 'TC/0001', 'issued_on' => '2026-12-07', 'admission_no' => '0412', 'full_name' => 'Kavya Murugan', 'father_name' => 'R. Murugan',
            'class' => 'Class 6 A', 'last_attended_on' => '2026-11-28', 'applied_on' => '2026-12-01', 'reason' => 'Family moving to Bengaluru',
            'going_to' => 'Kendriya Vidyalaya, Hebbal, Bengaluru', 'conduct' => 'Good', 'status' => 'Issued', 'cancelled_on' => null, 'cancel_reason' => null,
        ];

        return [
            $f('register.from', '2026-06-01'),
            $f('register.to', '2027-04-30'),
            $f('register.count', 2),
            $f('tcs', [$entry, [...$entry, 'tc_no' => 'TC/0002', 'admission_no' => '0413', 'full_name' => 'Arjun Selvam', 'father_name' => 'P. Selvam', 'class' => 'Class 9 B',
                'reason' => 'Parents transferred to Madurai', 'going_to' => null, 'status' => 'Cancelled', 'cancelled_on' => '2026-12-09', 'cancel_reason' => 'Date of birth wrong']]),
        ];
    }

    /** @return Builder<TransferCertificate> the TCs issued in the period, cancelled since or not */
    public function certificates(string $from, string $to): Builder
    {
        return TransferCertificate::query()->whereIn('status', [TcStatus::Issued->value, TcStatus::CancelPending->value, TcStatus::Cancelled->value])
            ->whereBetween('issued_on', [$from, $to]);
    }

    /**
     * Everything the template is given.
     *
     * @return array{register: array<string, mixed>, tcs: list<array<string, mixed>>}
     */
    public function build(string $from, string $to, string $language): array
    {
        $tcs = $this->certificates($from, $to)->with('student')->get()
            ->sort(fn (TransferCertificate $a, TransferCertificate $b) => strnatcasecmp((string) $a->tc_no, (string) $b->tc_no) ?: $a->id <=> $b->id)->values()
            ->map(function (TransferCertificate $tc) use ($language) {
                /** @var array{student: array<string, mixed>, tc: array<string, mixed>} $details */
                $details = $tc->details;
                $cancelled = $tc->status === TcStatus::Cancelled;

                return [
                    'tc_no' => $tc->tc_no,
                    'issued_on' => $tc->issued_on?->toDateString(),
                    'admission_no' => $tc->student->admission_no,
                    // As printed on the TC.
                    'full_name' => $details['student']['full_name'],
                    'father_name' => $details['student']['father_name'] ?? $details['student']['guardian_name'] ?? null,
                    'class' => trim("{$details['tc']['last_class']} {$details['tc']['section']}"),
                    'last_attended_on' => $tc->last_attended_on->toDateString(),
                    'applied_on' => $tc->applied_on->toDateString(),
                    'reason' => $tc->reason,
                    'going_to' => $tc->going_to,
                    'conduct' => $tc->conduct,
                    // A cancellation still waiting for the Principal leaves the TC issued.
                    'status' => __('students.registers.words.tc_status.'.($cancelled ? 'cancelled' : 'issued'), [], $language),
                    'cancelled_on' => $cancelled ? $tc->cancelled_at?->setTimezone('Asia/Kolkata')->toDateString() : null,
                    'cancel_reason' => $cancelled ? $tc->cancel_reason : null,
                ];
            })->values()->all();

        return ['register' => ['from' => $from, 'to' => $to, 'count' => count($tcs)], 'tcs' => array_values($tcs)];
    }
}
