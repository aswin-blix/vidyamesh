<?php

namespace App\Platform\Tenancy\Http\Controllers;

use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;

/**
 * Tells the web app which workspace this address belongs to, so the sign-in
 * page can show the right name and branding. Public: it returns only what a
 * school prints on its own letterhead.
 */
class WorkspaceController
{
    public function __invoke(Tenancy $tenancy): JsonResponse
    {
        $context = $tenancy->current();

        // The mobile app's address: no workspace until the person chooses a school.
        if ($context === null) {
            return response()->json(['data' => ['scope' => 'app', 'organization' => null, 'school' => null]]);
        }

        $organization = $context->scope === ScopeLevel::Platform ? null : Organization::query()->firstOrFail();
        $school = $context->scope === ScopeLevel::School ? School::query()->firstOrFail() : null;

        return response()->json([
            'data' => [
                'scope' => $context->scope->value,
                'organization' => $organization === null ? null : [
                    'id' => $organization->ulid,
                    'name' => $organization->name,
                ],
                'school' => $school === null ? null : [
                    'id' => $school->ulid,
                    'name' => $school->name,
                    'name_local' => $school->name_local,
                    'branding' => $school->branding,
                ],
            ],
        ]);
    }
}
