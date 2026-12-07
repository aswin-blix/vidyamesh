<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Actions\SaveFinancial;
use App\Modules\Staff\Actions\SaveStaffRecords;
use App\Modules\Staff\Http\Requests\FinancialRequest;
use App\Modules\Staff\Http\Requests\QualificationRequest;
use App\Modules\Staff\Http\Requests\StaffDocumentRequest;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Models\StaffQualification;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\UserDirectory;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A member of staff's qualifications, documents, PAN and bank account (decision 101). */
class StaffRecordsController
{
    /** Documents running out within this many days are marked. */
    public const EXPIRING_DAYS = 60;

    public function __construct(private readonly FileStorage $files, private readonly UserDirectory $users) {}

    public function index(string $staff): JsonResponse
    {
        return response()->json(['data' => $this->records($this->staff($staff))]);
    }

    public function addQualification(QualificationRequest $request, string $staff, SaveStaffRecords $save): JsonResponse
    {
        $found = $this->staff($staff);
        /** @var array{kind: string, title: string, institution?: ?string, year?: ?int, hours?: ?string, file?: ?string} $data */
        $data = $request->validated();
        $save->addQualification($found, $data, $this->userId($request));

        return response()->json(['data' => $this->records($found)], 201);
    }

    public function addDocument(StaffDocumentRequest $request, string $staff, SaveStaffRecords $save): JsonResponse
    {
        $found = $this->staff($staff);
        /** @var array{kind: string, title?: ?string, number?: ?string, expires_on?: ?string, file: string} $data */
        $data = $request->validated();
        $save->addDocument($found, $data, $this->userId($request));

        return response()->json(['data' => $this->records($found)], 201);
    }

    public function verify(Request $request, string $kind, string $record, SaveStaffRecords $save): JsonResponse
    {
        $found = $this->record($kind, $record);
        $save->verify($found, $this->userId($request));

        return response()->json(['data' => $this->records($found->staff)]);
    }

    public function remove(Request $request, string $kind, string $record, SaveStaffRecords $save): JsonResponse
    {
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => __('staff.records.reason_needed')]);
        }
        $found = $this->record($kind, $record);
        $save->remove($found, $reason, $this->userId($request));

        return response()->json(['data' => $this->records($found->staff)]);
    }

    /** PAN and the account number whole: every call is logged. */
    public function financial(string $staff, SaveFinancial $financial): JsonResponse
    {
        return response()->json(['data' => $financial->show($this->staff($staff))]);
    }

    public function saveFinancial(FinancialRequest $request, string $staff, SaveFinancial $financial): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array{password: string, pan?: ?string, bank_account_no?: ?string, bank_ifsc?: ?string, bank_name?: ?string} $data */
        $data = $request->validated();
        $saved = $financial->save($this->staff($staff), $data, $user);

        return response()->json(['data' => self::maskedFinancial($saved)]);
    }

    /** @return array{pan: ?string, bank: ?array{account: string, ifsc: ?string, name: ?string}} */
    public static function maskedFinancial(Staff $s): array
    {
        return [
            'pan' => $s->pan_last4 === null ? null : "XXXXXX{$s->pan_last4}",
            'bank' => $s->bank_account_last4 === null ? null : ['account' => "XXXX{$s->bank_account_last4}", 'ifsc' => $s->bank_ifsc, 'name' => $s->bank_name],
        ];
    }

    private function staff(string $ulid): Staff
    {
        return Staff::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function record(string $kind, string $ulid): StaffQualification|StaffDocument
    {
        $model = $kind === 'qualifications' ? StaffQualification::class : StaffDocument::class;

        return $model::query()->with('staff')->where('ulid', $ulid)->firstOrFail();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /** @return array{qualifications: list<array<string, mixed>>, documents: list<array<string, mixed>>, training_hours: array<int, string>} */
    private function records(Staff $staff): array
    {
        $qualifications = StaffQualification::query()->with('file')->where('staff_id', $staff->id)->get();
        $documents = StaffDocument::query()->with('file')->where('staff_id', $staff->id)->get();
        $ids = array_values(array_unique(array_map('intval', array_filter([
            ...$qualifications->pluck('verified_by')->all(), ...$qualifications->pluck('removed_by')->all(),
            ...$documents->pluck('verified_by')->all(), ...$documents->pluck('removed_by')->all(),
        ]))));
        $names = $this->users->names($ids);
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $kept = fn ($a, $b) => [$a->removed_at !== null, -$a->id] <=> [$b->removed_at !== null, -$b->id];

        $hours = [];
        foreach ($qualifications->where('kind.value', 'training')->whereNull('removed_at') as $q) {
            $year = $q->year ?? (int) $q->created_at->format('Y');
            $hours[$year] = (string) BigDecimal::of($hours[$year] ?? '0')->plus(BigDecimal::of($q->hours ?? '0'))->toScale(1);
        }
        krsort($hours);

        return [
            'qualifications' => array_values($qualifications->sort($kept)->map(fn (StaffQualification $q) => [
                'id' => $q->ulid, 'kind' => $q->kind->value, 'title' => $q->title, 'institution' => $q->institution, 'year' => $q->year, 'hours' => $q->hours,
                ...$this->common($q, $q->file, $names),
            ])->all()),
            'documents' => array_values($documents->sort($kept)->map(fn (StaffDocument $d) => [
                'id' => $d->ulid, 'kind' => $d->kind->value, 'title' => $d->title, 'number' => $d->number,
                'expires_on' => $d->expires_on?->toDateString(),
                'expiry' => match (true) {
                    $d->expires_on === null => null,
                    $d->expires_on->lessThan($today) => 'expired',
                    $d->expires_on->lessThanOrEqualTo($today->addDays(self::EXPIRING_DAYS)) => 'expiring',
                    default => 'valid',
                },
                ...$this->common($d, $d->file, $names),
            ])->all()),
            'training_hours' => $hours,
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, mixed>
     */
    private function common(StaffQualification|StaffDocument $r, ?StoredFile $file, array $names): array
    {
        return [
            'file' => $file === null ? null : [
                'id' => $file->ulid, 'name' => $file->original_name, 'type' => $file->mime,
                'url' => $file->isScannedClean() ? $this->files->downloadUrl($file)['url'] : null,
            ],
            'verified_on' => $r->verified_at?->setTimezone('Asia/Kolkata')->toDateString(),
            'verified_by' => $r->verified_by === null ? null : ($names[$r->verified_by] ?? null),
            'removed_on' => $r->removed_at?->setTimezone('Asia/Kolkata')->toDateString(),
            'removed_reason' => $r->removed_reason,
            'removed_by' => $r->removed_by === null ? null : ($names[$r->removed_by] ?? null),
        ];
    }
}
