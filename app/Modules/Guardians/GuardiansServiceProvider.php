<?php

namespace App\Modules\Guardians;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Modules\ModuleServiceProvider;

/** Guardians (decision 94): a student's parents and guardians, their links, siblings and the family view. */
class GuardiansServiceProvider extends ModuleServiceProvider
{
    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        AuditSubjects::register('guardian', Guardian::class);
        AuditSubjects::register('guardian_link', GuardianLink::class);
    }
}
