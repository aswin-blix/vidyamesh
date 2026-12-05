<?php

namespace App\Platform\Approvals\Http\Controllers;

use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Http\Requests\UpdateWorkflowRequest;
use App\Platform\Approvals\Models\ApprovalStep;
use App\Platform\Approvals\Models\ApprovalWorkflow;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Who approves what in this school, and above which amounts. A change applies to new
 * requests; requests already waiting keep the steps they were made with.
 */
class WorkflowController
{
    public function __construct(private readonly Approvals $approvals, private readonly Tenancy $tenancy, private readonly AuditLogger $audit) {}

    public function index(): JsonResponse
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);

        // Reading the list makes each school's rows from the module defaults, so what is shown is what applies.
        $rows = DB::transaction(fn () => collect(Approvals::definitions())
            ->map(fn ($definition) => $this->present($this->approvals->workflow($definition)))
            ->values());

        return response()->json(['data' => $rows]);
    }

    public function update(UpdateWorkflowRequest $request, string $key): JsonResponse
    {
        abort_unless($this->tenancy->require()->isSchool(), 404);

        try {
            $definition = Approvals::definition($key);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        $workflow = DB::transaction(function () use ($request, $definition) {
            $workflow = $this->approvals->workflow($definition);
            $workflow = ApprovalWorkflow::query()->whereKey($workflow->id)->lockForUpdate()->firstOrFail();
            $before = $this->present($workflow);

            /** @var list<array{role?: ?string, person?: ?string, min_amount?: ?string, escalate_after_hours?: ?int, escalate_to?: ?string}> $steps */
            $steps = array_values((array) $request->input('steps', []));
            $rows = [];
            foreach ($steps as $index => $step) {
                $rows[] = [
                    'step_no' => $index + 1,
                    'approver_role_id' => isset($step['role']) ? $this->roleId($step['role'], "steps.{$index}.role") : null,
                    'approver_user_id' => isset($step['person']) ? $this->staffUserId($step['person'], "steps.{$index}.person") : null,
                    'min_amount' => $step['min_amount'] ?? null,
                    'escalate_after_hours' => $step['escalate_after_hours'] ?? null,
                    'escalate_to_role_id' => isset($step['escalate_to']) ? $this->roleId($step['escalate_to'], "steps.{$index}.escalate_to") : null,
                ];
            }

            $workflow->forceFill(['is_active' => $request->boolean('is_active'), 'min_amount' => $request->input('min_amount')])->save();
            ApprovalStep::query()->where('approval_workflow_id', $workflow->id)->delete();
            foreach ($rows as $row) {
                ApprovalStep::query()->create(['approval_workflow_id' => $workflow->id, ...$row]);
            }

            $after = $this->present($workflow->refresh());
            $this->audit->record('approval_workflow.updated', $workflow,
                old: ['is_active' => $before['is_active'], 'min_amount' => $before['min_amount'], 'steps' => $before['steps']],
                new: ['is_active' => $after['is_active'], 'min_amount' => $after['min_amount'], 'steps' => $after['steps']],
                label: $after['label']);

            return $workflow;
        });

        return response()->json(['data' => $this->present($workflow)]);
    }

    /** @return array{key: string, label: string, is_active: bool, min_amount: ?string, steps: list<array<string, mixed>>} */
    private function present(ApprovalWorkflow $workflow): array
    {
        $steps = $workflow->steps()->with(['role', 'user', 'escalateTo'])->get();

        return [
            'key' => $workflow->key,
            'label' => (string) __(Approvals::definition($workflow->key)->label),
            'is_active' => $workflow->is_active,
            'min_amount' => $workflow->min_amount,
            'steps' => array_values($steps->map(fn (ApprovalStep $step) => [
                'step' => $step->step_no,
                'role' => $step->role === null ? null : ['id' => $step->role->ulid, 'name' => $step->role->name],
                'person' => $step->user?->name,
                'min_amount' => $step->min_amount,
                'escalate_after_hours' => $step->escalate_after_hours,
                'escalate_to' => $step->escalateTo === null ? null : ['id' => $step->escalateTo->ulid, 'name' => $step->escalateTo->name],
            ])->all()),
        ];
    }

    /** A role of this school, or of its organization. Row-level security hides every other. */
    private function roleId(string $ulid, string $field): int
    {
        $id = Role::query()->where('ulid', $ulid)->value('id');

        return is_int($id) ? $id : throw ValidationException::withMessages([$field => __('approvals.role_not_here')]);
    }

    private function staffUserId(string $membershipUlid, string $field): int
    {
        $userId = Membership::query()
            ->where('ulid', $membershipUlid)
            ->where('school_id', $this->tenancy->require()->schoolId)
            ->where('member_type', MemberType::Staff->value)
            ->where('status', MembershipStatus::Active->value)
            ->value('user_id');

        return is_int($userId) ? $userId : throw ValidationException::withMessages([$field => __('approvals.person_not_here')]);
    }
}
