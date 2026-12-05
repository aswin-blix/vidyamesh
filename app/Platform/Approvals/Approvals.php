<?php

namespace App\Platform\Approvals;

use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Approvals\Enums\Decision;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Events\ApprovalDecided;
use App\Platform\Approvals\Events\ApprovalStepStarted;
use App\Platform\Approvals\Models\ApprovalAction;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Approvals\Models\ApprovalStep;
use App\Platform\Approvals\Models\ApprovalWorkflow;
use App\Platform\Audit\AuditLogger;
use App\Platform\Modules\Ownership;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * The approval workflow engine (document 11, Section 1).
 *
 *     $request = $approvals->request('fees.refund', $refund, 'Refund ₹4,650 to Kavya Murugan',
 *         payload: ['amount' => '4650.00', 'mode' => 'neft'], amount: '4650.00');
 *
 * The module keeps its record "pending approval". When the last step approves, the workflow's
 * handler runs approved() in the same transaction; rejection, cancellation and an out-of-date
 * record run rejected().
 *
 * @phpstan-import-type Step from ApprovalRequest
 */
final class Approvals
{
    /** Who a request goes to when nobody holds the role its step names. */
    public const FALLBACK_ROLE = 'principal';

    /** A module's workflows are left out, and its requests frozen, while the module is off (decision 80). */
    public const KIND = 'approval_workflow';

    /** @var array<string, WorkflowDefinition> */
    private static array $definitions = [];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly Approvers $approvers,
        private readonly AuditLogger $audit,
    ) {}

    public static function define(WorkflowDefinition $definition): void
    {
        self::$definitions[$definition->key] = $definition;
        Ownership::record(self::KIND, $definition->key);
    }

    public static function definition(string $key): WorkflowDefinition
    {
        $definition = self::$definitions[$key] ?? throw new InvalidArgumentException("No approval workflow [{$key}] is defined.");
        Ownership::require(self::KIND, $key);

        return $definition;
    }

    public static function has(string $key): bool
    {
        return isset(self::$definitions[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return array<string, WorkflowDefinition> */
    public static function definitions(): array
    {
        ksort(self::$definitions);

        return Ownership::only(self::KIND, self::$definitions);
    }

    /**
     * Ask for approval. If no step applies, the request is approved at once (and recorded).
     *
     * @param  array<string, mixed>  $payload  what will happen, as the approver sees it
     * @param  ?string  $amount  decimal string, such as "4650.00"
     */
    public function request(string $workflow, Model $subject, string $title, array $payload = [], ?string $amount = null): ApprovalRequest
    {
        $definition = self::definition($workflow);
        $context = $this->tenancy->require();

        if (! $context->isSchool() || $context->userId === null) {
            throw new LogicException('Approval is requested by a person, in a school.');
        }

        $amount = $amount === null ? null : (string) BigDecimal::of($amount)->toScale(2);

        return DB::transaction(function () use ($definition, $subject, $title, $payload, $amount, $context) {
            $workflow = $this->workflow($definition);
            $steps = $this->applicableSteps($workflow, $amount);
            $now = CarbonImmutable::now('UTC');

            try {
                $request = ApprovalRequest::query()->create([
                    'approval_workflow_id' => $workflow->id,
                    'workflow_key' => $definition->key,
                    'subject_type' => $subject->getMorphClass(),
                    'subject_id' => $subject->getKey(),
                    'subject_fingerprint' => $this->fingerprint($subject),
                    'title' => mb_substr($title, 0, 200),
                    'payload' => $payload,
                    'amount' => $amount,
                    'steps' => $steps,
                    'status' => $steps === [] ? RequestStatus::Approved : RequestStatus::Pending,
                    'current_step' => $steps[0]['step_no'] ?? null,
                    'requested_by' => $context->userId,
                    'requested_at' => $now,
                    'decided_at' => $steps === [] ? $now : null,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['approval' => __('approvals.already_pending')]);
            }

            $this->audit->record('approval.requested', $request, new: ['workflow' => $definition->key, 'amount' => $amount], label: $request->title);

            if ($steps === []) {
                $this->act($request, Decision::AutoApproved, null);
                $this->handler($request)->approved($request);

                return $request;
            }

            $this->enterStep($request, $steps[0]);

            return $request;
        });
    }

    /** Approve the current step. The last approval runs the handler. */
    public function approve(ApprovalRequest $request, int $userId, ?string $comment = null): ApprovalRequest
    {
        $this->refuseDuringSupportSession();

        return DB::transaction(function () use ($request, $userId, $comment) {
            $request = $this->lockOpen($request);
            $onBehalfOf = $this->mayAct($request, $userId);

            if ($this->isOutOfDate($request)) {
                return $this->close($request, RequestStatus::Expired, Decision::Expired, null, null);
            }

            $this->act($request, Decision::Approved, $userId, $onBehalfOf, $comment);
            $this->audit->record('approval.approved', $request, new: ['step' => $request->current_step, 'on_behalf_of' => $onBehalfOf], label: $request->title);

            $next = $this->stepAfter($request);

            if ($next !== null) {
                $request->forceFill(['current_step' => $next['step_no'], 'escalated_to_role_id' => null])->save();
                $this->enterStep($request, $next);

                return $request;
            }

            $this->finish($request, RequestStatus::Approved);
            $this->handler($request)->approved($request);
            event(new ApprovalDecided($request, RequestStatus::Approved, $userId, $comment));

            return $request;
        });
    }

    public function reject(ApprovalRequest $request, int $userId, string $comment): ApprovalRequest
    {
        $this->refuseDuringSupportSession();

        return DB::transaction(function () use ($request, $userId, $comment) {
            $request = $this->lockOpen($request);
            $onBehalfOf = $this->mayAct($request, $userId);

            return $this->close($request, RequestStatus::Rejected, Decision::Rejected, $userId, $comment, $onBehalfOf);
        });
    }

    /** The requester withdraws a request that is still waiting. */
    public function cancel(ApprovalRequest $request, int $userId, ?string $comment = null): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $userId, $comment) {
            $request = $this->lockOpen($request);

            if ($request->requested_by !== $userId) {
                throw ValidationException::withMessages(['approval' => __('approvals.only_requester_cancels')]);
            }

            return $this->close($request, RequestStatus::Cancelled, Decision::Cancelled, $userId, $comment);
        });
    }

    /** Whether this person can decide the request now (themselves or standing in for someone). */
    public function canAct(ApprovalRequest $request, int $userId): bool
    {
        try {
            $this->mayAct($request, $userId);

            return true;
        } catch (ValidationException) {
            return false;
        }
    }

    /**
     * Requests waiting for this person, directly or as someone's stand-in today.
     *
     * @return Builder<ApprovalRequest>
     */
    public function waitingFor(int $userId): Builder
    {
        $people = [$userId, ...$this->approvers->delegatorsFor($userId)];
        $roles = $this->approvers->rolesOf($people);

        return ApprovalRequest::query()
            ->where('status', RequestStatus::Pending->value)
            ->whereNotIn('workflow_key', Ownership::off(self::KIND))
            ->where('requested_by', '<>', $userId)
            ->where(function ($query) use ($people, $roles): void {
                $query->whereIn('current_user_id', $people)
                    ->orWhereIn('current_role_id', $roles)
                    ->orWhereIn('escalated_to_role_id', $roles);
            });
    }

    /** Hand overdue steps to their escalation role. Run hourly for every school. */
    public function escalateOverdue(CarbonImmutable $now): int
    {
        $count = 0;

        ApprovalRequest::query()
            ->where('status', RequestStatus::Pending->value)
            // Requests of a module that is off wait as they are until it is back.
            ->whereNotIn('workflow_key', Ownership::off(self::KIND))
            ->whereNull('escalated_to_role_id')
            ->whereNotNull('step_started_at')
            ->orderBy('id')
            ->each(function (ApprovalRequest $request) use ($now, &$count): void {
                $step = $request->currentStepDetails();

                if ($step === null || $step['escalate_after_hours'] === null || $step['escalate_to_role_id'] === null
                    || $request->step_started_at === null
                    || $request->step_started_at->addHours($step['escalate_after_hours'])->isAfter($now)) {
                    return;
                }

                DB::transaction(function () use ($request, $step): void {
                    $request->forceFill(['escalated_to_role_id' => $step['escalate_to_role_id']])->save();
                    $this->act($request, Decision::Escalated, null, comment: 'overdue');
                    $this->audit->record('approval.escalated', $request, new: ['step' => $request->current_step, 'reason' => 'overdue'], label: $request->title);
                });
                $count++;
            });

        return $count;
    }

    /** This school's row for the workflow, made from the module's defaults the first time. */
    public function workflow(WorkflowDefinition $definition): ApprovalWorkflow
    {
        $workflow = ApprovalWorkflow::query()->createOrFirst(['key' => $definition->key], ['min_amount' => $definition->minAmount]);

        if ($workflow->wasRecentlyCreated) {
            $number = 1;
            foreach ($definition->steps as $step) {
                $roleId = $this->schoolRole($step->role);
                if ($roleId === null) {
                    continue;
                }

                ApprovalStep::query()->create([
                    'approval_workflow_id' => $workflow->id,
                    'step_no' => $number++,
                    'approver_role_id' => $roleId,
                    'min_amount' => $step->minAmount,
                    'escalate_after_hours' => $step->escalateAfterHours,
                    'escalate_to_role_id' => $step->escalateTo === null ? null : $this->schoolRole($step->escalateTo),
                ]);
            }
        }

        return $workflow;
    }

    /** @return list<Step> */
    private function applicableSteps(ApprovalWorkflow $workflow, ?string $amount): array
    {
        if (! $workflow->is_active || ! $this->reaches($amount, $workflow->min_amount)) {
            return [];
        }

        $steps = [];
        foreach ($workflow->steps()->get() as $step) {
            if ($this->reaches($amount, $step->min_amount)) {
                $steps[] = [
                    'step_no' => $step->step_no,
                    'role_id' => $step->approver_role_id,
                    'user_id' => $step->approver_user_id,
                    'escalate_after_hours' => $step->escalate_after_hours,
                    'escalate_to_role_id' => $step->escalate_to_role_id,
                ];
            }
        }

        return $steps;
    }

    /** A threshold applies when there is none, or the amount is at or above it. With no amount, a threshold always applies. */
    private function reaches(?string $amount, ?string $threshold): bool
    {
        return $threshold === null || $amount === null || BigDecimal::of($amount)->isGreaterThanOrEqualTo($threshold);
    }

    /**
     * Start a step. If nobody but the requester could approve it, it goes to the Principal
     * at once and the School Admin is warned (document 11, Section 1).
     *
     * @param  Step  $step
     */
    private function enterStep(ApprovalRequest $request, array $step): void
    {
        $request->forceFill([
            'current_role_id' => $step['role_id'],
            'current_user_id' => $step['user_id'],
            'step_started_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $people = $step['user_id'] !== null ? [$step['user_id']] : $this->approvers->holdersOf((int) $step['role_id']);

        if (array_diff($people, [$request->requested_by]) !== []) {
            event(new ApprovalStepStarted($request, $this->withStandIns($people, $request)));

            return;
        }

        $principal = $this->schoolRole(self::FALLBACK_ROLE);
        $request->forceFill(['escalated_to_role_id' => $principal])->save();
        $this->act($request, Decision::Escalated, null, comment: 'no_approver');
        $this->audit->record('approval.escalated', $request, new: ['step' => $request->current_step, 'reason' => 'no_approver'], label: $request->title);

        $principals = $principal === null ? [] : $this->approvers->holdersOf($principal);
        event(new ApprovalStepStarted($request, $this->withStandIns($principals, $request), unassignedRoleId: $step['role_id']));
    }

    /**
     * @param  list<int>  $people
     * @return list<int> these people and whoever stands in for them today, never the requester
     */
    private function withStandIns(array $people, ApprovalRequest $request): array
    {
        $everyone = array_unique([...$people, ...$this->approvers->delegatesFor($people)]);

        return array_values(array_diff($everyone, [$request->requested_by]));
    }

    /** @return ?Step */
    private function stepAfter(ApprovalRequest $request): ?array
    {
        foreach ($request->steps as $step) {
            if ($step['step_no'] > (int) $request->current_step) {
                return $step;
            }
        }

        return null;
    }

    /**
     * @return ?int the person this user stands in for, or null when acting for themselves
     *
     * @throws ValidationException
     */
    private function mayAct(ApprovalRequest $request, int $userId): ?int
    {
        if ($request->requested_by === $userId) {
            throw ValidationException::withMessages(['approval' => __('approvals.own_request')]);
        }

        // Themselves first, then each person they stand in for today, but never the requester.
        $people = [$userId, ...array_diff($this->approvers->delegatorsFor($userId), [$request->requested_by])];

        foreach ($people as $person) {
            if ($this->qualifies($request, $person)) {
                return $person === $userId ? null : $person;
            }
        }

        throw ValidationException::withMessages(['approval' => __('approvals.not_yours')]);
    }

    private function qualifies(ApprovalRequest $request, int $userId): bool
    {
        if ($request->current_user_id === $userId) {
            return true;
        }

        $roles = $this->approvers->rolesOf([$userId]);

        return ($request->current_role_id !== null && in_array($request->current_role_id, $roles, true))
            || ($request->escalated_to_role_id !== null && in_array($request->escalated_to_role_id, $roles, true));
    }

    private function lockOpen(ApprovalRequest $request): ApprovalRequest
    {
        $locked = ApprovalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

        if (! $locked->isPending()) {
            throw ValidationException::withMessages(['approval' => __('approvals.already_decided')]);
        }

        return $locked;
    }

    private function close(ApprovalRequest $request, RequestStatus $status, Decision $decision, ?int $actor, ?string $comment, ?int $onBehalfOf = null): ApprovalRequest
    {
        $this->act($request, $decision, $actor, $onBehalfOf, $comment);
        $this->audit->record("approval.{$decision->value}", $request, new: ['step' => $request->current_step, 'on_behalf_of' => $onBehalfOf], reason: $comment, label: $request->title);
        $this->finish($request, $status);
        $this->handler($request)->rejected($request);
        event(new ApprovalDecided($request, $status, $actor, $comment));

        return $request;
    }

    private function finish(ApprovalRequest $request, RequestStatus $status): void
    {
        $request->forceFill([
            'status' => $status,
            'current_step' => null,
            'current_role_id' => null,
            'current_user_id' => null,
            'decided_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    private function act(ApprovalRequest $request, Decision $decision, ?int $actor, ?int $onBehalfOf = null, ?string $comment = null): void
    {
        ApprovalAction::query()->create([
            'approval_request_id' => $request->id,
            'step_no' => $request->current_step,
            'actor_id' => $actor,
            'on_behalf_of' => $onBehalfOf,
            'decision' => $decision,
            'comment' => $comment,
            'acted_at' => CarbonImmutable::now('UTC'),
        ]);
    }

    private function isOutOfDate(ApprovalRequest $request): bool
    {
        $subject = $request->subject()->first();

        return $subject === null || ! hash_equals($request->subject_fingerprint, $this->fingerprint($subject));
    }

    private function fingerprint(Model $subject): string
    {
        // As stored, not as held in memory: a value set as 5 reads back as "5".
        $subject = $subject->newQuery()->whereKey($subject->getKey())->first() ?? $subject;
        $values = $subject instanceof ApprovalSubject
            ? $subject->approvalFingerprint()
            : array_diff_key($subject->getAttributes(), array_flip(array_filter([$subject->getCreatedAtColumn(), $subject->getUpdatedAtColumn()])));
        ksort($values);

        return hash('sha256', (string) json_encode($values));
    }

    private function handler(ApprovalRequest $request): ApprovalHandler
    {
        $handler = app(self::definition($request->workflow_key)->handler);

        if (! $handler instanceof ApprovalHandler) {
            throw new LogicException("The handler of approval workflow [{$request->workflow_key}] must implement ApprovalHandler.");
        }

        return $handler;
    }

    private function schoolRole(string $templateKey): ?int
    {
        $id = Role::query()->where('school_id', $this->tenancy->require()->schoolId)->where('template_key', $templateKey)->value('id');

        return is_int($id) ? $id : null;
    }

    /** Support signed in as someone may not approve or reject for them (decision 76). */
    private function refuseDuringSupportSession(): void
    {
        if (app(Tenancy::class)->current()?->isImpersonated() === true) {
            abort(403, __('auth.impersonation.not_allowed'));
        }
    }
}
