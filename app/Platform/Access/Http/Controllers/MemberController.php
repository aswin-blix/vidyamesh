<?php

namespace App\Platform\Access\Http\Controllers;

use App\Platform\Access\Actions\SetMemberRoles;
use App\Platform\Access\Http\Requests\SetMemberRolesRequest;
use App\Platform\Access\Http\Resources\MemberResource;
use App\Platform\Access\Models\Role;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** The people of this school or organization, and the roles each holds here. */
class MemberController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $scope = $this->scope();
        $request->validate([
            'type' => ['nullable', Rule::enum(MemberType::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(['name', '-name'])],
            'per_page' => ['nullable', 'integer', Rule::in([25, 50, 100])],
        ]);
        $type = $request->input('type', $scope->school_id === null ? MemberType::Organization->value : MemberType::Staff->value);
        $search = trim((string) $request->input('search', ''));

        $members = Membership::query()
            ->where('access_scope_id', $scope->id)
            ->where('member_type', $type)
            // Only public columns of users are readable here, so the subquery selects just the ID.
            ->when($search !== '', fn ($q) => $q->whereIn('user_id', User::query()->select('id')->where(
                'name', 'ilike', '%'.addcslashes($search, '%_\\').'%',
            )))
            ->with(['user', 'roles' => fn ($q) => $q->where('roles.access_scope_id', $scope->id)])
            ->orderBy(
                User::query()->select('name')->whereColumn('users.id', 'memberships.user_id'),
                $request->input('sort') === '-name' ? 'desc' : 'asc',
            )
            ->orderBy('memberships.id')
            ->paginate((int) $request->input('per_page', 50));

        return MemberResource::collection($members);
    }

    public function updateRoles(SetMemberRolesRequest $request, Membership $membership, SetMemberRoles $set): MemberResource
    {
        $scope = $this->scope();
        abort_if($membership->access_scope_id !== $scope->id, 404);

        $ids = $request->roleIds();
        $roles = Role::query()->whereIn('ulid', $ids)->get();

        abort_if($roles->count() !== count($ids), 422, __('access.role_elsewhere'));

        /** @var User $actor */
        $actor = $request->user();
        $set->handle($scope, $membership, $roles->toBase(), $actor);

        return new MemberResource($membership->load(['user', 'roles' => fn ($q) => $q->where('roles.access_scope_id', $scope->id)]));
    }
}
