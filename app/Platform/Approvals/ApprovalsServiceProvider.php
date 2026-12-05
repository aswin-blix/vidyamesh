<?php

namespace App\Platform\Approvals;

use App\Platform\Approvals\Events\ApprovalDecided;
use App\Platform\Approvals\Events\ApprovalStepStarted;
use App\Platform\Approvals\Listeners\NotifyApprovalPeople;
use App\Platform\Approvals\Models\ApprovalDelegation;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Approvals\Models\ApprovalWorkflow;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\MessageTemplates;
use App\Platform\Messaging\TemplateDefinition;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** Modules declare their workflows with Approvals::define() in their own providers. */
class ApprovalsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        AuditSubjects::register('approval_request', ApprovalRequest::class);
        AuditSubjects::register('approval_workflow', ApprovalWorkflow::class);
        AuditSubjects::register('approval_delegation', ApprovalDelegation::class);

        $both = [Channel::InApp, Channel::Email];
        MessageTemplates::define(new TemplateDefinition('approvals.waiting', MessageCategory::Service, ['requester', 'title'], $both));
        MessageTemplates::define(new TemplateDefinition('approvals.approved', MessageCategory::Service, ['title'], $both));
        MessageTemplates::define(new TemplateDefinition('approvals.rejected', MessageCategory::Service, ['title', 'decided_by', 'comment'], $both));
        MessageTemplates::define(new TemplateDefinition('approvals.expired', MessageCategory::Service, ['title'], [Channel::InApp]));
        MessageTemplates::define(new TemplateDefinition('approvals.no_approver', MessageCategory::Service, ['role', 'title'], $both));

        Event::listen(ApprovalStepStarted::class, [NotifyApprovalPeople::class, 'stepStarted']);
        Event::listen(ApprovalDecided::class, [NotifyApprovalPeople::class, 'decided']);
    }
}
