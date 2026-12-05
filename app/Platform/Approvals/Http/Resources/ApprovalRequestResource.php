<?php

namespace App\Platform\Approvals\Http\Resources;

use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalAction;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property ApprovalRequest $resource */
class ApprovalRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $approval = $this->resource;
        $userId = (int) app(Tenancy::class)->require()->userId;
        $label = Approvals::has($approval->workflow_key) ? __(Approvals::definition($approval->workflow_key)->label) : $approval->workflow_key;

        return [
            'id' => $approval->ulid,
            'workflow' => ['key' => $approval->workflow_key, 'label' => $label],
            'title' => $approval->title,
            'amount' => $approval->amount,
            'status' => $approval->status->value,
            'requested_by' => ['id' => $approval->requester?->ulid, 'name' => $approval->requester?->name],
            'requested_at' => $approval->requested_at->toIso8601String(),
            'decided_at' => $approval->decided_at?->toIso8601String(),
            'waiting_on' => $approval->isPending() ? [
                'step' => $approval->current_step,
                'steps' => count($approval->steps),
                'role' => $approval->currentRole?->name,
                'person' => $approval->currentUser?->name,
                'escalated_to' => $approval->escalatedTo?->name,
            ] : null,
            'can_act' => $approval->isPending() && app(Approvals::class)->canAct($approval, $userId),
            'can_cancel' => $approval->isPending() && $approval->requested_by === $userId,
            'payload' => $this->when($request->routeIs('approvals.show', 'approvals.approve', 'approvals.reject', 'approvals.cancel'), fn () => $approval->payload),
            'actions' => $this->when($request->routeIs('approvals.show', 'approvals.approve', 'approvals.reject', 'approvals.cancel'), fn () => $approval->actions->map(fn (ApprovalAction $action) => [
                'decision' => $action->decision->value,
                'step' => $action->step_no,
                'by' => $action->actor?->name,
                'on_behalf_of' => $action->onBehalfOf?->name,
                'comment' => $action->comment,
                'at' => $action->acted_at->toIso8601String(),
            ])->values()->all()),
        ];
    }
}
