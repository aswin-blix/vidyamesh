<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\Staff\Actions\StaffSignIns;
use App\Modules\Staff\Models\Staff;
use App\Platform\Access\CurrentScope;
use App\Platform\Access\Models\Role;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** A member of staff's sign-in (decision 103): seen with the staff record, given and ended by those who manage roles. */
class StaffSignInController
{
    public function __construct(private readonly StaffSignIns $signIns) {}

    public function show(Request $request, string $staff): JsonResponse
    {
        return response()->json(['data' => $this->present($request, $this->find($staff))]);
    }

    public function give(Request $request, string $staff): JsonResponse
    {
        $roles = $request->input('roles');
        if (! is_array($roles) || array_filter($roles, fn ($r) => ! is_string($r)) !== []) {
            throw ValidationException::withMessages(['roles' => __('staff.sign_in.roles_needed')]);
        }
        $found = $this->find($staff);
        /** @var User $actor */
        $actor = $request->user();
        $this->signIns->give($found, array_values($roles), $actor);

        return response()->json(['data' => $this->present($request, $found)], 201);
    }

    public function resend(Request $request, string $staff): JsonResponse
    {
        $found = $this->find($staff);
        $this->signIns->resend($found);

        return response()->json(['data' => $this->present($request, $found)]);
    }

    public function end(Request $request, string $staff): JsonResponse
    {
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['reason' => __('staff.records.reason_needed')]);
        }
        $found = $this->find($staff);
        $this->signIns->end($found, $reason);

        return response()->json(['data' => $this->present($request, $found)]);
    }

    private function find(string $ulid): Staff
    {
        return Staff::query()->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function present(Request $request, Staff $staff): array
    {
        $membership = $this->signIns->membership($staff);
        $person = $membership === null ? null : $this->signIns->person($membership);
        $scopeId = app(CurrentScope::class)->get()?->id;
        $manages = (bool) $request->user()?->can('access.role.manage');

        return [
            'status' => match (true) {
                $membership === null => 'none',
                $membership->status === MembershipStatus::Active => 'active',
                default => 'ended',
            },
            'membership' => $membership?->ulid,
            'login' => $person === null ? null : ($person->email ?? $person->mobile),
            'has_password' => $person?->hasPassword() ?? false,
            'last_used_at' => $membership?->last_used_at?->toIso8601String(),
            'roles' => $membership === null ? [] : $membership->roles->where('access_scope_id', $scopeId)->map(fn (Role $r) => ['id' => $r->ulid, 'name' => $r->name])->values()->all(),
            // What the person may give, for the dialog.
            'choices' => $manages ? Role::query()->where('access_scope_id', $scopeId)->orderBy('name')->get()->map(fn (Role $r) => ['id' => $r->ulid, 'name' => $r->name])->all() : [],
            'can_manage' => $manages,
            'contact' => $staff->email ?? $staff->mobile,
        ];
    }
}
