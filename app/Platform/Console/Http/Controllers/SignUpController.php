<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\ApproveSignUpRequest;
use App\Platform\Console\Http\Requests\ReasonRequest;
use App\Platform\Console\SignUps\Enums\SignUpStatus;
use App\Platform\Console\SignUps\Models\SignUp;
use App\Platform\Console\SignUps\Models\SignUpDocument;
use App\Platform\Console\SignUps\SignUps;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Plans\Models\Plan;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Console → Sign-ups: schools waiting to join, and the decision on each (decision 74). */
class SignUpController
{
    public function __construct(private readonly SignUps $signUps, private readonly Tenancy $tenancy) {}

    public function index(Request $request): JsonResponse
    {
        $status = SignUpStatus::tryFrom((string) $request->query('status', ''));
        $search = trim((string) $request->query('search', ''));

        $page = SignUp::query()->with('plan')
            // Unconfirmed emails are not yet sign-ups anyone needs to look at.
            ->where('status', '<>', SignUpStatus::EmailPending->value)
            ->when($status !== null, fn ($q) => $q->where('status', $status?->value))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
                $q->where(fn ($w) => $w->whereLike('organization_name', $like)->orWhereLike('school_name', $like)
                    ->orWhereLike('contact_email', $like)->orWhereLike('city', $like));
            })
            // Waiting ones oldest first, the order they should be looked at; anything else newest first.
            ->when($status === SignUpStatus::Submitted, fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->orderByDesc('updated_at'))
            ->orderByDesc('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 25))));

        return response()->json([
            'data' => collect($page->items())->map(fn (SignUp $s) => $this->summary($s))->all(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'waiting' => SignUp::query()->where('status', SignUpStatus::Submitted->value)->count(),
            ],
        ]);
    }

    public function show(string $signUp): JsonResponse
    {
        return response()->json(['data' => $this->detail($this->find($signUp))]);
    }

    public function document(string $signUp, string $document): JsonResponse
    {
        $row = $this->find($signUp);
        $file = $row->documents()->where('ulid', $document)->firstOrFail();

        // Staff open a file only once it has been scanned clean.
        if ($file->scan_status->value !== 'clean') {
            throw ValidationException::withMessages(['file' => __('signups.not_scanned')]);
        }

        return response()->json(['data' => ['url' => $this->signUps->documentUrl($file)]]);
    }

    public function approve(ApproveSignUpRequest $request, string $signUp): JsonResponse
    {
        $row = $this->find($signUp);
        $data = $request->validated();
        $plan = Plan::on('platform')->where('ulid', $data['plan'])->first()
            ?? throw ValidationException::withMessages(['plan' => __('console.plans.unknown')]);

        $result = $this->signUps->approve($row, $plan, (string) $data['organization_slug'], (string) $data['school_slug'], $this->staffId());

        return response()->json(['data' => [...$this->detail($row->refresh()), 'organization_id' => $result['organization']->ulid]]);
    }

    public function requestChanges(ReasonRequest $request, string $signUp): JsonResponse
    {
        $row = $this->signUps->requestChanges($this->find($signUp), (string) $request->validated('reason'), $this->staffId());

        return response()->json(['data' => $this->detail($row)]);
    }

    public function reject(ReasonRequest $request, string $signUp): JsonResponse
    {
        $row = $this->signUps->reject($this->find($signUp), (string) $request->validated('reason'), $this->staffId());

        return response()->json(['data' => $this->detail($row)]);
    }

    private function find(string $ulid): SignUp
    {
        return SignUp::query()->where('ulid', $ulid)->where('status', '<>', SignUpStatus::EmailPending->value)->firstOrFail();
    }

    private function staffId(): int
    {
        return (int) $this->tenancy->require()->userId;
    }

    /** @return array<string, mixed> */
    private function summary(SignUp $signUp): array
    {
        return [
            'id' => $signUp->ulid,
            'status' => $signUp->status->value,
            'organization_name' => $signUp->organization_name,
            'school_name' => $signUp->school_name,
            'city' => $signUp->city,
            'state' => $signUp->state,
            'board' => $signUp->board->value,
            'contact_name' => $signUp->contact_name,
            'plan' => $signUp->plan?->name,
            'submitted_at' => $signUp->submitted_at?->toIso8601String(),
            'created_at' => $signUp->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(SignUp $signUp): array
    {
        $decidedBy = $signUp->decided_by === null ? null : app(UserDirectory::class)->find($signUp->decided_by);
        $organization = $signUp->organization_id === null ? null : Organization::on('platform')->find($signUp->organization_id);

        return [
            ...$this->summary($signUp),
            'organization_type' => $signUp->organization_type->value,
            'affiliation_no' => $signUp->affiliation_no,
            'udise_code' => $signUp->udise_code,
            'address' => $signUp->address,
            'pin_code' => $signUp->pin_code,
            'slug' => $signUp->slug,
            'contact_designation' => $signUp->contact_designation,
            'contact_mobile' => $signUp->contact_mobile,
            'contact_email' => $signUp->contact_email,
            'plan_id' => $signUp->plan?->ulid,
            'email_verified_at' => $signUp->email_verified_at?->toIso8601String(),
            'mobile_verified_at' => $signUp->mobile_verified_at?->toIso8601String(),
            'decided_at' => $signUp->decided_at?->toIso8601String(),
            'decided_by' => $decidedBy?->name,
            'review_note' => $signUp->review_note,
            'organization' => $organization === null ? null : ['id' => $organization->ulid, 'name' => $organization->name],
            'documents' => $signUp->documents()->whereNotNull('uploaded_at')->orderBy('kind')->orderByDesc('id')->get()
                ->map(fn (SignUpDocument $d) => [...PublicSignUpController::presentDocument($d), 'replaced' => $d->replaced_at !== null])->all(),
            'missing' => $this->signUps->missing($signUp),
        ];
    }
}
