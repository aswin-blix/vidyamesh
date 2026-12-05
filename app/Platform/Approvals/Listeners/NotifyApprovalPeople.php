<?php

namespace App\Platform\Approvals\Listeners;

use App\Platform\Access\Models\Role;
use App\Platform\Access\PermissionHolders;
use App\Platform\Approvals\Enums\RequestStatus;
use App\Platform\Approvals\Events\ApprovalDecided;
use App\Platform\Approvals\Events\ApprovalStepStarted;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Messaging\Messaging;

/**
 * Tells people about approvals through the messaging pipeline (decisions 63 and 65):
 * approvers when a step waits for them, the requester when it is decided, and the people who
 * manage workflows when a step had nobody to approve it.
 */
final class NotifyApprovalPeople
{
    public function __construct(
        private readonly Messaging $messaging,
        private readonly UserDirectory $users,
        private readonly PermissionHolders $holders,
    ) {}

    public function stepStarted(ApprovalStepStarted $event): void
    {
        $request = $event->request;

        if ($event->approvers !== []) {
            $this->messaging->toUsers($event->approvers)->about($request)
                ->template('approvals.waiting', ['requester' => $this->name($request->requested_by), 'title' => $request->title])
                ->send();
        }

        if ($event->unassignedRoleId !== null) {
            $role = Role::query()->whereKey($event->unassignedRoleId)->value('name');

            $this->messaging->toMembers($this->holders->memberships('approvals.workflow.edit'))->about($request)
                ->template('approvals.no_approver', ['role' => (string) $role, 'title' => $request->title])
                ->send();
        }
    }

    public function decided(ApprovalDecided $event): void
    {
        $request = $event->request;

        $message = match ($event->status) {
            RequestStatus::Approved => ['approvals.approved', ['title' => $request->title]],
            RequestStatus::Rejected => ['approvals.rejected', ['title' => $request->title, 'decided_by' => $this->name($event->decidedBy), 'comment' => (string) $event->comment]],
            RequestStatus::Expired => ['approvals.expired', ['title' => $request->title]],
            default => null,
        };

        if ($message !== null) {
            $this->messaging->toUsers([$request->requested_by])->about($request)->template(...$message)->send();
        }
    }

    private function name(?int $userId): string
    {
        return $userId === null ? '' : ($this->users->find($userId)->name ?? '');
    }
}
