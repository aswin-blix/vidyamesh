<?php

namespace App\Modules\Fees;

use App\Modules\Fees\Approvals\FeeStructureHandler;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Modules\ModuleServiceProvider;

/**
 * Fees (decision 111), an optional module. Phase 4a M2 part A: fee groups and fee heads; part B:
 * fee structures and installments, approved by the Principal (decision 112).
 */
class FeesServiceProvider extends ModuleServiceProvider
{
    public const STRUCTURE_WORKFLOW = 'fees.structure_approval';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        AuditSubjects::register('fee_group', FeeGroup::class);
        AuditSubjects::register('fee_head', FeeHead::class);
        AuditSubjects::register('fee_structure', FeeStructure::class);
        Approvals::define(new WorkflowDefinition(self::STRUCTURE_WORKFLOW, 'fees.structure_workflow', FeeStructureHandler::class, [new StepDefinition('principal')]));
    }
}
