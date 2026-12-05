<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\ClientContext;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Services\SignInTickets;
use App\Platform\Identity\Store\Impersonations;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Support sessions on a school's address (decision 76): taking up the console's link, leaving
 * with Exit, and the school's own list of them.
 */
class SupportSessionController extends Controller
{
    public const TICKET = 'impersonation';

    public function __construct(
        private readonly Impersonations $sessions,
        private readonly UserDirectory $users,
    ) {}

    public function redeem(Request $request, SignInTickets $tickets, SignIn $signIn, Tenancy $tenancy): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'size:64']]);

        $ticket = $tickets->redeem(self::TICKET, (string) $request->input('token'));
        $session = $ticket === null ? null : $this->sessions->running((int) $ticket['impersonation_id']);
        $context = $tenancy->current();

        $valid = $session !== null && $context !== null
            && $ticket['host'] === $request->getHost()
            && $ticket['ip'] === $request->ip()
            && $context->schoolId === $session->school_id;

        if (! $valid) {
            throw ValidationException::withMessages(['token' => __('auth.handoff_invalid')]);
        }

        $user = $signIn->asImpersonation($request, $session, $this->sessions);

        return $this->signedIn($request, ['user' => $user, 'memberships' => $signIn->membershipsHere($user, $request)->where('id', $session->membership_id)->values()]);
    }

    /** Ends the session and signs this browser out; the answer says where the console is. */
    public function exit(Request $request): JsonResponse
    {
        $id = $request->session()->get(SignIn::SESSION_IMPERSONATION);
        $session = is_int($id) ? $this->sessions->find($id) : null;

        if ($session === null) {
            throw ValidationException::withMessages(['session' => __('auth.impersonation.none')]);
        }

        $this->sessions->end($session, ImpersonationEnd::Exit);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['url' => ClientContext::origin($request, 'admin.'.config('tenancy.base_domain')).'/console/support-sessions']);
    }

    /** This school's support sessions, newest first. */
    public function index(Request $request): JsonResponse
    {
        $this->sessions->closeExpired();

        $page = Impersonation::query()->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(min(100, max(10, (int) $request->query('per_page', 25))));

        /** @var list<Impersonation> $rows */
        $rows = $page->items();

        return response()->json([
            'data' => array_map(fn (Impersonation $s) => [
                'id' => $s->ulid,
                // Platform staff are not members here: their names come from the directory.
                'by' => $this->users->find($s->impersonator_id)?->name,
                'as' => $this->users->find($s->user_id)?->name,
                'reason' => $s->reason,
                'started_at' => $s->started_at->toIso8601String(),
                'expires_at' => $s->expires_at->toIso8601String(),
                'ended_at' => $s->ended_at?->toIso8601String(),
                'end_reason' => $s->end_reason?->value,
                'running' => $s->isRunning(),
            ], $rows),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage()],
        ]);
    }

    /**
     * For GET /me: the banner's facts, or null outside a support session.
     *
     * @return array{by: ?string, until: string, reason: string}|null
     */
    public static function describe(Request $request): ?array
    {
        $id = $request->hasSession() ? $request->session()->get(SignIn::SESSION_IMPERSONATION) : null;
        $session = is_int($id) ? app(Impersonations::class)->find($id) : null;

        if ($session === null) {
            return null;
        }

        /** @var User|null $staff */
        $staff = app(UserDirectory::class)->find($session->impersonator_id);

        return ['by' => $staff?->name, 'until' => $session->expires_at->toIso8601String(), 'reason' => $session->reason];
    }
}
