<?php

namespace App\Modules\Fees;

use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Modules\ModuleServiceProvider;

/**
 * Fees (decision 111), an optional module. Phase 4a M2 part A: fee groups and fee heads.
 */
class FeesServiceProvider extends ModuleServiceProvider
{
    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        AuditSubjects::register('fee_group', FeeGroup::class);
        AuditSubjects::register('fee_head', FeeHead::class);
    }
}
