<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Actions\TransferCertificates;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Enums\TcStatus;
use App\Modules\Students\Http\Requests\CancelTcRequest;
use App\Modules\Students\Http\Requests\PrepareTcRequest;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\TransferCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Transfer certificates (decision 107): the TC register, a student's TCs, asking for one and for its cancellation. */
class TransferCertificateController
{
    /** What the register shows: by default the TCs issued, cancelled or waiting to be cancelled. */
    private const SHOWING = [
        'register' => [TcStatus::Issued, TcStatus::CancelPending, TcStatus::Cancelled],
        'pending' => [TcStatus::Pending],
        'refused' => [TcStatus::Refused],
        'all' => null,
    ];

    public function __construct(private readonly TransferCertificates $certificates) {}

    public function index(Request $request): JsonResponse
    {
        $showing = (string) $request->query('status', 'register');
        if (! array_key_exists($showing, self::SHOWING)) {
            throw ValidationException::withMessages(['status' => __('students.tc.filter_unknown')]);
        }
        $statuses = self::SHOWING[$showing] === null ? null : array_map(fn (TcStatus $s) => $s->value, self::SHOWING[$showing]);
        $search = trim((string) $request->query('search', ''));

        $page = TransferCertificate::query()->with(['student', 'document'])
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', (array) $statuses))
            ->when($search !== '', function ($q) use ($search) {
                $escaped = addcslashes($search, '%_\\');
                $q->where(fn ($q) => $q->whereLike('tc_no', "%{$escaped}%")
                    ->orWhereIn('student_id', Student::query()->whereLike('full_name', "%{$escaped}%")->orWhereLike('admission_no', $escaped)->select('id')));
            })
            // Numbered ones by number, newest first; the rest by when they were asked for.
            ->orderByDesc('issued_on')->orderByDesc('tc_no')->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 50), 10), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (TransferCertificate $tc) => $this->row($tc))->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage()],
        ]);
    }

    /** A student's TCs, newest first, and whether another may be asked for now. */
    public function forStudent(Request $request, string $student): JsonResponse
    {
        $found = Student::query()->where('ulid', $student)->firstOrFail();
        $certificates = TransferCertificate::query()->with(['student', 'document'])->where('student_id', $found->id)->orderByDesc('id')->get();
        $standing = $certificates->contains(fn (TransferCertificate $tc) => in_array($tc->status, [TcStatus::Pending, TcStatus::Issued, TcStatus::CancelPending], true));
        $left = $found->status === StudentStatus::Active ? null : StudentEnrollment::query()->where('student_id', $found->id)
            ->whereIn('status', [EnrollmentStatus::Withdrawn->value, EnrollmentStatus::TransferredOut->value, EnrollmentStatus::Completed->value])->whereNotNull('left_on')->orderByDesc('left_on')->first();

        return response()->json([
            'data' => $certificates->map(fn (TransferCertificate $tc) => $this->row($tc))->all(),
            'meta' => [
                'may_ask' => ! $standing && ($found->status === StudentStatus::Active || $left !== null),
                // A student who has left keeps the day they left as the last day attended.
                'last_attended_on' => $left?->left_on?->toDateString(),
            ],
        ]);
    }

    public function store(PrepareTcRequest $request, string $student): JsonResponse
    {
        $found = Student::query()->where('ulid', $student)->firstOrFail();
        /** @var array{language: string, last_attended_on?: ?string, applied_on: string, reason: string, going_to?: ?string, conduct: string, promotion: string, working_days?: ?int, days_present?: ?int, remarks?: ?string} $input */
        $input = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, $request->validated());
        $this->certificates->prepare($found, $input, (int) $request->user()?->getAuthIdentifier());

        return $this->forStudent($request, $student)->setStatusCode(201);
    }

    public function cancel(CancelTcRequest $request, string $certificate): JsonResponse
    {
        $tc = TransferCertificate::query()->where('ulid', $certificate)->firstOrFail();
        $this->certificates->askToCancel($tc, trim((string) $request->validated('reason')), (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->row($tc->load(['student', 'document']))]);
    }

    /** @return array<string, mixed> */
    private function row(TransferCertificate $tc): array
    {
        /** @var array{student: array<string, mixed>, tc: array<string, mixed>} $details */
        $details = $tc->details;

        return [
            'id' => $tc->ulid,
            'tc_no' => $tc->tc_no,
            'status' => $tc->status->value,
            'language' => $tc->language,
            'student' => ['id' => $tc->student->ulid, 'name' => $tc->student->full_name, 'admission_no' => $tc->student->admission_no],
            'class' => trim("{$details['tc']['last_class']} {$details['tc']['section']}"),
            'last_attended_on' => $tc->last_attended_on->toDateString(),
            'applied_on' => $tc->applied_on->toDateString(),
            'reason' => $tc->reason,
            'going_to' => $tc->going_to,
            'issued_on' => $tc->issued_on?->toDateString(),
            'document_id' => $tc->document?->ulid,
            'cancel_reason' => $tc->cancel_reason,
            'asked_on' => $tc->created_at->setTimezone('Asia/Kolkata')->toDateString(),
        ];
    }
}
