<?php

namespace App\Platform\Audit\Http\Controllers;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Audit\Http\Requests\AuditLogIndexRequest;
use App\Platform\Audit\Http\Resources\AuditLogResource;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Searching the audit log. Row-level security decides which entries this scope sees:
 * a school its own, an organization its own and its schools', the platform its own.
 */
class AuditLogController
{
    private const TIMEZONE = 'Asia/Kolkata';

    public function index(AuditLogIndexRequest $request): AnonymousResourceCollection
    {
        $query = AuditLog::query()->with(['user', 'impersonator', 'school']);

        if ($request->filled('user')) {
            $query->whereIn('user_id', User::query()->select('id')->where('ulid', (string) $request->input('user')));
        }

        if ($request->filled('event')) {
            $event = (string) $request->input('event');
            // "role" finds role.created, role.updated and role.deleted.
            $query->where(fn ($q) => $q->where('event', $event)->orWhere('event', 'like', addcslashes($event, '%_\\').'.%'));
        }

        if ($request->filled('subject_type')) {
            $type = (string) $request->input('subject_type');
            $model = AuditSubjects::model($type);
            $subject = $model === null ? null : $model::query()->where('ulid', (string) $request->input('subject'))->first();
            $query->where('subject_type', $type)->where('subject_id', $subject?->getKey() ?? 0);
        }

        // Days are Indian calendar days; occurred_at is stored in UTC.
        if ($request->filled('from')) {
            $query->where('occurred_at', '>=', CarbonImmutable::parse((string) $request->input('from'), self::TIMEZONE)->startOfDay()->utc());
        }

        if ($request->filled('to')) {
            $query->where('occurred_at', '<', CarbonImmutable::parse((string) $request->input('to'), self::TIMEZONE)->addDay()->startOfDay()->utc());
        }

        $entries = $query->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate((int) $request->input('per_page', 50));

        return AuditLogResource::collection($entries);
    }

    /** The people who appear in the log here, for the filter. */
    public function people(): JsonResponse
    {
        $people = User::query()
            ->whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id'))
            ->orderBy('name')
            ->limit(500)
            ->get(['ulid', 'name'])
            ->map(fn (User $user) => ['id' => $user->ulid, 'name' => $user->name]);

        return response()->json(['data' => $people, 'subject_types' => AuditSubjects::types()]);
    }
}
