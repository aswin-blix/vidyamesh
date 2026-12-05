<?php

namespace App\Platform\Access\Http\Controllers;

use App\Platform\Access\Actions\DeleteRole;
use App\Platform\Access\Actions\SaveRole;
use App\Platform\Access\Http\Requests\SaveRoleRequest;
use App\Platform\Access\Http\Resources\RoleResource;
use App\Platform\Access\Models\Role;
use App\Platform\Tenancy\Enums\ScopeLevel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The roles here: this scope's own, and (in a school) the organization's,
 * which apply inside the school but are changed only by the organization.
 */
class RoleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->scope();

        $roles = Role::query()
            ->with('permissions')
            ->withCount('assignments')
            ->get()
            // This scope's roles first, then the organization's.
            ->sortBy(fn (Role $role) => ($role->level === ScopeLevel::School ? '0' : '1').mb_strtolower($role->name))
            ->values();

        return RoleResource::collection($roles);
    }

    public function show(Role $role): RoleResource
    {
        $this->scope();

        return new RoleResource($role->load('permissions')->loadCount('assignments'));
    }

    public function store(SaveRoleRequest $request, SaveRole $save): JsonResponse
    {
        $role = $save->handle($this->scope(), null, $request->role());

        return (new RoleResource($role->loadCount('assignments')))->response()->setStatusCode(201);
    }

    public function update(SaveRoleRequest $request, Role $role, SaveRole $save): RoleResource
    {
        return new RoleResource($save->handle($this->scope(), $role, $request->role())->loadCount('assignments'));
    }

    public function destroy(Role $role, DeleteRole $delete): JsonResponse
    {
        $this->scope();
        $delete->handle($role);

        return response()->json(null, 204);
    }
}
