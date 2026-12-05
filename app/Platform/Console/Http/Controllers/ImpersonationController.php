<?php

namespace App\Platform\Console\Http\Controllers;

use App\Platform\Console\Http\Requests\StartImpersonationRequest;
use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Identity\Http\Controllers\SupportSessionController;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\ClientContext;
use App\Platform\Identity\Services\SignInTickets;
use App\Platform\Identity\Store\Impersonations;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Models\School;
use Illuminate\Http\JsonResponse;

/** Console → support sessions: signing in as a school user, and the list of sessions (decision 76). */
class ImpersonationController
{
    /** Seconds the link to the school's address stays valid. */
    private const LINK_SECONDS = 60;

    public function __construct(
        private readonly Impersonations $sessions,
        private readonly UserDirectory $users,
    ) {}

    /** The people who can be signed in as at a school. */
    public function people(string $school): JsonResponse
    {
        $row = School::on('platform')->where('ulid', $school)->firstOrFail();

        return response()->json(['data' => $this->sessions->peopleIn($row)->map(fn (Membership $m) => [
            'membership' => $m->ulid,
            'name' => $m->user?->name,
            'type' => $m->member_type->value,
            'roles' => $m->roles->pluck('name')->values()->all(),
        ])->values()->all()]);
    }

    /** Starts the session and gives the single-use link that opens it on the school's address. */
    public function store(StartImpersonationRequest $request, SignInTickets $tickets): JsonResponse
    {
        /** @var User $staff */
        $staff = $request->user();
        /** @var array{school: string, membership: string, reason: string, minutes: int|string} $data */
        $data = $request->validated();
        $school = School::on('platform')->where('ulid', $data['school'])->firstOrFail();

        $session = $this->sessions->start($staff, $school, $data['membership'], trim($data['reason']), (int) $data['minutes'], $request->ip());

        $host = $school->slug.'.'.config('tenancy.base_domain');
        $token = $tickets->issue(SupportSessionController::TICKET, ['impersonation_id' => $session->id, 'host' => $host, 'ip' => $request->ip()], self::LINK_SECONDS);

        return response()->json(['data' => [
            ...$this->present($session),
            'url' => ClientContext::origin($request, $host).'/auth/impersonate?token='.$token,
        ]], 201);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->sessions->recent()->map(fn (Impersonation $s) => $this->present($s))->values()->all()]);
    }

    public function destroy(string $session): JsonResponse
    {
        $row = $this->sessions->findByPublicId($session) ?? abort(404);
        $this->sessions->end($row, ImpersonationEnd::Console);

        return response()->json(['data' => $this->present($row->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(Impersonation $session): array
    {
        $school = School::on('platform')->find($session->school_id);

        return [
            'id' => $session->ulid,
            'by' => $this->users->find($session->impersonator_id)?->name,
            'as' => $this->users->find($session->user_id)?->name,
            'school' => $school === null ? null : ['id' => $school->ulid, 'name' => $school->name],
            'reason' => $session->reason,
            'started_at' => $session->started_at->toIso8601String(),
            'expires_at' => $session->expires_at->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'end_reason' => $session->end_reason?->value,
            'running' => $session->isRunning(),
        ];
    }
}
