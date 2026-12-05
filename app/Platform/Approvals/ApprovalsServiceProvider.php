<?php

namespace App\Platform\Approvals;

use App\Platform\Approvals\Models\ApprovalDelegation;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Approvals\Models\ApprovalWorkflow;
use App\Platform\Audit\AuditSubjects;
use Illuminate\Support\ServiceProvider;

/** Modules declare their workflows with Approvals::define() in their own providers. */
class ApprovalsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        AuditSubjects::register('approval_request', ApprovalRequest::class);
        AuditSubjects::register('approval_workflow', ApprovalWorkflow::class);
        AuditSubjects::register('approval_delegation', ApprovalDelegation::class);
    }
}
