<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\Staff\Actions\RelieveStaff;
use App\Modules\Staff\Actions\SaveStaff;
use App\Modules\Staff\Contracts\TeachingScope;
use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Http\Requests\RelieveStaffRequest;
use App\Modules\Staff\Http\Requests\StaffRequest;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffDocument;
use App\Modules\Staff\Support\Workload;
use App\Platform\Files\FileStorage;
use App\Platform\Tenancy\Models\State;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The school's staff (decision 100). Those with the directory view get name, designation,
 * department, photo and mobile number; the rest of the record is for `staff.profile.view`.
 */
class StaffController
{
    /** Working staff by name (or `?status=relieved|all`), filtered by department, designation, type and search; 50 a page. */
    public function index(Request $request, FileStorage $files): JsonResponse
    {
        $whole = $this->wholeRecord($request);
        $status = (string) $request->query('status', 'active');
        if (! in_array($status, ['active', 'relieved', 'all'], true) || (! $whole && $status !== 'active')) {
            throw ValidationException::withMessages(['status' => __('staff.filter_unknown')]);
        }
        $search = trim((string) $request->query('search', ''));
        $digits = preg_replace('/\D+/', '', $search) ?? '';

        $page = Staff::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($request->filled('department'), fn ($q) => $q->whereIn('department_id', Department::query()->where('ulid', (string) $request->query('department'))->select('id')))
            ->when($request->filled('designation'), fn ($q) => $q->whereIn('designation_id', Designation::query()->where('ulid', (string) $request->query('designation'))->select('id')))
            ->when($request->filled('type'), fn ($q) => $q->where('staff_type', (string) $request->query('type')))
            // Decision 101: who still needs police verification, or has a document expired or running out.
            ->when($whole && $request->query('compliance') === 'police', fn ($q) => $q->whereNull('police_verified_on'))
            ->when($whole && $request->query('compliance') === 'documents', fn ($q) => $q->whereIn('id', StaffDocument::query()->whereNull('removed_at')
                ->whereNotNull('expires_on')->where('expires_on', '<=', now('Asia/Kolkata')->addDays(StaffRecordsController::EXPIRING_DAYS)->toDateString())->select('staff_id')))
            ->when($search !== '', function ($q) use ($search, $digits) {
                $escaped = addcslashes($search, '%_\\');
                $q->where(fn ($q) => $q->whereLike('full_name', "%{$escaped}%")->orWhereLike('name_local', "%{$escaped}%")
                    ->orWhereLike('employee_code', $escaped)
                    ->when(strlen($digits) >= 5, fn ($q) => $q->orWhereLike('mobile', "%{$digits}%")));
            })
            ->with(['department', 'designation', 'photo'])
            ->orderBy('full_name')
            ->paginate(min(max($request->integer('per_page', 50), 10), 100));

        return response()->json([
            'data' => collect($page->items())->map(fn (Staff $s) => $this->row($s, $whole, $files))->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage()],
        ]);
    }

    /** What the filters and forms choose from: departments, designations, working staff (for "reports to") and states. */
    public function choices(Request $request): JsonResponse
    {
        $whole = $this->wholeRecord($request);

        return response()->json(['data' => [
            'departments' => Department::query()->active()->orderBy('name')->get()->map(fn (Department $d) => ['id' => $d->ulid, 'name' => $d->name])->all(),
            'designations' => Designation::query()->active()->orderBy('name')->get()->map(fn (Designation $d) => ['id' => $d->ulid, 'name' => $d->name])->all(),
            'managers' => $whole ? Staff::query()->working()->with('designation')->orderBy('full_name')->get()
                ->map(fn (Staff $s) => ['id' => $s->ulid, 'name' => $s->full_name, 'designation' => $s->designation?->name])->all() : [],
            'states' => $whole ? State::query()->orderBy('name')->get()->map(fn (State $s) => ['code' => $s->gst_code, 'name' => $s->name])->all() : [],
        ]]);
    }

    public function store(StaffRequest $request, SaveStaff $save, FileStorage $files): JsonResponse
    {
        $staff = $save->add($request->validated(), $this->userId($request));

        return response()->json(['data' => $this->record($staff->refresh(), $files)], 201);
    }

    public function show(Request $request, string $staff, FileStorage $files): JsonResponse
    {
        $found = $this->find($staff);
        if (! $this->wholeRecord($request)) {
            abort_unless($found->status === StaffStatus::Active, 404);

            return response()->json(['data' => [...$this->row($found->load(['department', 'designation', 'photo']), false, $files), 'directory' => true]]);
        }

        return response()->json(['data' => $this->record($found, $files)]);
    }

    /**
     * The signed-in person's own staff record (decision 103), with this year's teaching: what
     * every member of staff may see of themselves. No PAN or bank details.
     */
    public function mine(TeachingScope $scope, FileStorage $files): JsonResponse
    {
        $id = $scope->staffId() ?? abort(404);
        $staff = Staff::query()->findOrFail($id);
        $year = AcademicYear::query()->where('is_current', true)->first();
        $record = $this->record($staff, $files);
        unset($record['financial'], $record['custom_fields']);

        return response()->json(['data' => [
            ...$record,
            'teaching' => $year === null || $staff->staff_type !== StaffType::Teaching ? null : (Workload::rows($year, $staff)[0] ?? null),
        ]]);
    }

    public function update(StaffRequest $request, string $staff, SaveStaff $save, FileStorage $files): JsonResponse
    {
        $saved = $save->update($this->find($staff), $request->validated(), $this->userId($request));

        return response()->json(['data' => $this->record($saved->refresh(), $files)]);
    }

    public function relieve(RelieveStaffRequest $request, string $staff, RelieveStaff $relieve, FileStorage $files): JsonResponse
    {
        $relieved = $relieve->handle($this->find($staff), (string) $request->validated('relieved_on'), trim((string) $request->validated('reason')), $this->userId($request));

        return response()->json(['data' => $this->record($relieved->refresh(), $files)]);
    }

    private function find(string $ulid): Staff
    {
        return Staff::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function wholeRecord(Request $request): bool
    {
        return (bool) $request->user()?->can('staff.profile.view');
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /** @return array<string, mixed> one row of the list; the directory's part of a record */
    private function row(Staff $s, bool $whole, FileStorage $files): array
    {
        return [
            'id' => $s->ulid,
            'name' => $s->full_name,
            'name_local' => $s->name_local,
            'designation' => $s->designation?->name,
            'department' => $s->department?->name,
            'mobile' => $s->mobile,
            'staff_type' => $s->staff_type->value,
            'photo' => $this->photo($s, $files),
            ...($whole ? ['employee_code' => $s->employee_code, 'status' => $s->status->value, 'joined_on' => $s->joined_on->toDateString()] : []),
        ];
    }

    /** @return ?array{id: string, url: ?string} */
    private function photo(Staff $s, FileStorage $files): ?array
    {
        $photo = $s->photo;

        return $photo === null ? null : [
            'id' => $photo->ulid,
            'url' => $photo->isScannedClean() ? $files->downloadUrl($photo, thumbnail: $photo->thumbnail_path !== null)['url'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function record(Staff $s, FileStorage $files): array
    {
        $s->load(['department', 'designation', 'reportsTo', 'photo']);
        $state = isset($s->address['state']) ? State::query()->where('gst_code', $s->address['state'])->value('name') : null;

        return [
            'id' => $s->ulid,
            'employee_code' => $s->employee_code,
            'full_name' => $s->full_name,
            'name_local' => $s->name_local,
            'gender' => $s->gender->value,
            'date_of_birth' => $s->date_of_birth?->toDateString(),
            'mobile' => $s->mobile,
            'email' => $s->email,
            'staff_type' => $s->staff_type->value,
            'classification' => $s->classification?->value,
            'department' => $s->department === null ? null : ['id' => $s->department->ulid, 'name' => $s->department->name],
            'designation' => $s->designation === null ? null : ['id' => $s->designation->ulid, 'name' => $s->designation->name],
            'reports_to' => $s->reportsTo === null ? null : ['id' => $s->reportsTo->ulid, 'name' => $s->reportsTo->full_name],
            'joined_on' => $s->joined_on->toDateString(),
            'confirmed_on' => $s->confirmed_on?->toDateString(),
            'relieved_on' => $s->relieved_on?->toDateString(),
            'relieving_reason' => $s->relieving_reason,
            'status' => $s->status->value,
            'address' => $s->address === null ? null : [...$s->address, 'state_name' => $state],
            'police_verified_on' => $s->police_verified_on?->toDateString(),
            'aadhaar_last4' => $s->aadhaar_last4,
            // PAN and bank account, masked, for those who may see them (decision 101).
            'financial' => request()->user()?->can('staff.bank.view') ? StaffRecordsController::maskedFinancial($s) : null,
            'photo' => $this->photo($s, $files),
            'custom_fields' => $s->customFieldValues(),
            'reports' => Staff::query()->working()->where('reports_to_staff_id', $s->id)->orderBy('full_name')->get()
                ->map(fn (Staff $r) => ['id' => $r->ulid, 'name' => $r->full_name])->all(),
        ];
    }
}
