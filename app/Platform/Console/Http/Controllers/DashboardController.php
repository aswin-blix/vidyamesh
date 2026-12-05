<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Dashboard\PlatformDashboard;
use App\Platform\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Console → home: the platform's figures, each section only for those who may open its page (decision 77). */
class DashboardController
{
    public function __invoke(Request $request, PlatformDashboard $dashboard): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $sections = $dashboard->for($user);

        abort_if($sections === [], 403);

        return response()->json(['data' => $sections]);
    }
}
