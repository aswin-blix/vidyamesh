<?php

namespace App\Platform\Approvals\Http\Controllers;

use App\Platform\Approvals\Http\Requests\StoreDelegationRequest;
use App\Platform\Approvals\Models\ApprovalDelegation;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Someone to decide my approvals while I am away, and the people who asked me to. */
class DelegationController
{
    public function __construct(private readonly Tenancy $tenancy, private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        $userId = $this->userId();
        $today = now('Asia/Kolkata')->toDateString();

        $rows = ApprovalDelegation::query()
            ->where(fn ($q) => $q->where('delegator_id', $userId)->orWhere('delegate_id', $userId))
            ->whereDate('ends_on', '>=', $today)
            ->with(['delegator', 'delegate'])
            ->orderBy('starts_on')
            ->get();

        return response()->json(['data' => $rows->map(fn (ApprovalDelegation $d) => $this->present($d, $userId))->values()]);
    }

    /** Staff here who could stand in: name and membership ID only. */
    public function candidates(): JsonResponse
    {
        $userId = $this->userId();

        $members = Membership::query()
            ->where('school_id', $this->tenancy->require()->schoolId)
            ->where('member_type', MemberType::Staff->value)
            ->where('status', MembershipStatus::Active->value)
            ->where('user_id', '<>', $userId)
            ->with('user')
            ->get()
            ->map(fn (Membership $m) => ['id' => $m->ulid, 'name' => $m->user?->name])
            ->sortBy('name')
            ->values();

        return response()->json(['data' => $members]);
    }

    public function store(StoreDelegationRequest $request): JsonResponse
    {
        $context = $this->tenancy->require();
        $userId = $this->userId();

        $delegate = Membership::query()
            ->where('ulid', $request->input('delegate'))
            ->where('school_id', $context->schoolId)
            ->where('member_type', MemberType::Staff->value)
            ->where('status', MembershipStatus::Active->value)
            ->first() ?? throw ValidationException::withMessages(['delegate' => __('approvals.delegate_not_member')]);

        if ($delegate->user_id === $userId) {
            throw ValidationException::withMessages(['delegate' => __('approvals.delegate_self')]);
        }

        $delegation = ApprovalDelegation::query()->create([
            'delegator_id' => $userId,
            'delegate_id' => $delegate->user_id,
            'starts_on' => $request->input('starts_on'),
            'ends_on' => $request->input('ends_on'),
            'reason' => $request->input('reason'),
        ]);
        $delegation->load(['delegator', 'delegate']);

        $this->audit->record('approval_delegation.created', $delegation, new: [
            'delegate' => $delegation->delegate?->name,
            'starts_on' => $delegation->starts_on->toDateString(),
            'ends_on' => $delegation->ends_on->toDateString(),
        ], label: $delegation->delegate?->name);

        return response()->json(['data' => $this->present($delegation, $userId)], 201);
    }

    public function destroy(ApprovalDelegation $delegation): Response
    {
        abort_unless($delegation->delegator_id === $this->userId(), 404);

        $this->audit->record('approval_delegation.deleted', $delegation, old: [
            'delegate' => $delegation->delegate?->name,
            'starts_on' => $delegation->starts_on->toDateString(),
            'ends_on' => $delegation->ends_on->toDateString(),
        ], label: $delegation->delegate?->name);
        $delegation->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function present(ApprovalDelegation $delegation, int $userId): array
    {
        return [
            'id' => $delegation->ulid,
            'given' => $delegation->delegator_id === $userId,
            'delegator' => $delegation->delegator?->name,
            'delegate' => $delegation->delegate?->name,
            'starts_on' => $delegation->starts_on->toDateString(),
            'ends_on' => $delegation->ends_on->toDateString(),
            'reason' => $delegation->reason,
        ];
    }

    /** Approvals live in a school; on other addresses there is nothing here. */
    private function userId(): int
    {
        $context = $this->tenancy->require();
        abort_unless($context->isSchool(), 404);

        return (int) $context->userId;
    }
}
