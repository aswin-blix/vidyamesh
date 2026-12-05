<?php

namespace App\Platform\Access\Http\Controllers;

use App\Platform\Access\CurrentScope;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Models\AccessScope;

abstract class Controller
{
    /** Roles are managed on a school or organization address; platform roles in the console (decision 46). */
    protected function scope(): AccessScope
    {
        $scope = app(CurrentScope::class)->get();

        abort_if($scope === null || $scope->level === ScopeLevel::Platform, 404, __('access.not_here'));

        return $scope;
    }
}
