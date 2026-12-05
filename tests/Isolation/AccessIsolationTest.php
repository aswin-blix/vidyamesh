<?php

/*
| Role tables hold rows for the platform, every organization and every school.
| These tests read and write them through the application role, as module code
| will, and expect the database to refuse anything outside the tenant.
*/

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Database\QueryException;

beforeEach(fn () => $this->seedPeople());

function scopeIdOf(?int $schoolId, ?int $organizationId = null): int
{
    return AccessScope::on('platform')
        ->when($schoolId !== null, fn ($q) => $q->where('school_id', $schoolId), fn ($q) => $q->where('organization_id', $organizationId)->whereNull('school_id'))
        ->value('id');
}

it('shows no roles at all with no tenant context', function () {
    expect(Role::query()->count())->toBe(0)
        ->and(RoleAssignment::query()->count())->toBe(0);
});

it('shows a school its own roles and its organization\'s, never another school\'s or the platform\'s', function () {
    $levels = $this->inSchool($this->chennai, fn () => Role::query()->get()->groupBy(fn (Role $r) => $r->level->value)->map->count()->all());

    expect($levels)->toBe(['organization' => 2, 'school' => 24]);

    $schools = $this->inSchool($this->chennai, fn () => Role::query()->whereNotNull('school_id')->distinct()->pluck('school_id')->all());
    expect($schools)->toBe([$this->chennai->id]);
});

it('shows an organization its own roles and its schools\', never another organization\'s', function () {
    $organizations = $this->inOrganization($this->trustA, fn () => Role::query()->distinct()->pluck('organization_id')->all());
    $count = $this->inOrganization($this->trustA, fn () => Role::query()->count());

    expect($organizations)->toBe([$this->trustA->id])->and($count)->toBe(2 + 24 + 24);
});

it('refuses a role written into another school, the organization, or the platform', function (string $target) {
    $scopeId = match ($target) {
        'other school' => scopeIdOf($this->madurai->id),
        'organization' => scopeIdOf(null, $this->trustA->id),
        'platform' => AccessScope::on('platform')->where('level', 'platform')->value('id'),
    };

    expect(fn () => $this->inSchool($this->chennai, fn () => Role::query()->create(['access_scope_id' => $scopeId, 'name' => 'Intruder'])))
        ->toThrow(QueryException::class);
})->with(['other school', 'organization', 'platform']);

it('lets an organization change its own roles but not its schools\'', function () {
    $schoolRole = Role::on('platform')->where('school_id', $this->chennai->id)->where('template_key', 'librarian')->firstOrFail();
    $orgRole = Role::on('platform')->where('organization_id', $this->trustA->id)->whereNull('school_id')->where('template_key', 'chairman')->firstOrFail();

    $changed = $this->inOrganization($this->trustA, fn () => [
        Role::query()->whereKey($orgRole->id)->update(['description' => 'Trustees']),
        Role::query()->whereKey($schoolRole->id)->update(['description' => 'Taken over']),
    ]);

    expect($changed)->toBe([1, 0]);
});

it('does not let a school add permissions to its organization\'s roles', function () {
    $orgRole = Role::on('platform')->where('organization_id', $this->trustA->id)->whereNull('school_id')->where('template_key', 'chairman')->firstOrFail();
    $manage = Permission::on('platform')->where('name', 'access.role.manage')->value('id');

    expect(fn () => $this->inSchool($this->chennai, fn () => $orgRole->setConnection('tenant')->permissions()->attach($manage)))
        ->toThrow(QueryException::class);
});

it('does not let a school give its roles to another school\'s members, or another school\'s roles to its own', function () {
    $chennaiAdmin = Role::on('platform')->where('school_id', $this->chennai->id)->where('template_key', 'school_admin')->firstOrFail();
    $maduraiAdmin = Role::on('platform')->where('school_id', $this->madurai->id)->where('template_key', 'school_admin')->firstOrFail();
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $priyaChennai = $this->membershipOf($this->priya, $this->chennai, MemberType::Staff);
    $priyaMadurai = $this->membershipOf($this->priya, $this->madurai, MemberType::Staff);

    $attempt = fn (Role $role, $membership, int $scopeId) => fn () => $this->inSchool($this->chennai, fn () => RoleAssignment::query()->create([
        'role_id' => $role->id, 'membership_id' => $membership->id, 'access_scope_id' => $scopeId,
    ]));

    // Chennai's role, Madurai's member: the scopes differ, so the database refuses the pair.
    expect($attempt($chennaiAdmin, $priyaMadurai, $chennaiAdmin->access_scope_id))->toThrow(QueryException::class);
    expect($attempt($chennaiAdmin, $priyaMadurai, $priyaMadurai->access_scope_id))->toThrow(QueryException::class);
    // Madurai's role, Chennai's member.
    expect($attempt($maduraiAdmin, $priyaChennai, $maduraiAdmin->access_scope_id))->toThrow(QueryException::class);
});

it('keeps the permission catalogue read-only for the application', function () {
    expect(fn () => $this->inSchool($this->chennai, fn () => Permission::query()->create(['name' => 'fees.receipt.forge', 'module' => 'fees', 'levels' => ['school']])))
        ->toThrow(QueryException::class);
});

it('fills a role\'s school from its scope, whatever the application sends', function () {
    $role = $this->inSchool($this->chennai, function () {
        $role = new Role(['access_scope_id' => scopeIdOf($this->chennai->id), 'name' => 'Office']);
        $role->forceFill(['school_id' => $this->madurai->id, 'level' => 'platform'])->save();

        return $role->refresh();
    });

    expect($role->school_id)->toBe($this->chennai->id)->and($role->level->value)->toBe('school');
});
