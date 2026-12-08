<?php

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Models\AccessScope;
use App\Platform\Tenancy\Models\School;
use Tests\Support\Browser;
use Tests\TestCase;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

function chennaiRole(string $templateKey): Role
{
    return Role::on('platform')->where('template_key', $templateKey)
        ->where('school_id', School::on('platform')->where('slug', 'sri-vidya-chennai')->value('id'))
        ->firstOrFail();
}

/** A staff member at Chennai holding a role of their own that has exactly these permissions. */
function staffWith(TestCase $t, array $permissions): Browser
{
    // Runs as the test case, to reach its helpers.
    return (function () use ($permissions) {
        $person = $this->makeUser('Karthik Subramanian', '9840012345');
        $membership = $this->grant($person, MemberType::Staff, school: $this->chennai);
        $scope = AccessScope::on('platform')->where('school_id', $this->chennai->id)->firstOrFail();
        $role = Role::on('platform')->create(['access_scope_id' => $scope->id, 'name' => 'Office manager']);
        $role->permissions()->attach(Permission::on('platform')->whereIn('name', $permissions)->pluck('id'));
        RoleAssignment::on('platform')->create(['role_id' => $role->id, 'membership_id' => $membership->id, 'access_scope_id' => $scope->id]);

        return $this->signIn(self::HOST_CHENNAI, '9840012345');
    })->call($t);
}

it('lists this school\'s roles, then the organization\'s, which the school cannot change', function () {
    $roles = collect($this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/access/roles')->assertOk()->json('data'));

    expect($roles->where('level', 'school'))->toHaveCount(24)
        ->and($roles->where('level', 'organization')->pluck('name')->all())->toEqualCanonicalizing(['Chairman / Trustee', 'Group Admin'])
        ->and($roles->where('level', 'organization')->every(fn ($r) => $r['can_edit'] === false))->toBeTrue()
        ->and($roles->firstWhere('name', 'School Admin')['members'])->toBe(1)
        // Never another school's roles.
        ->and($roles)->toHaveCount(26);
});

it('lists the permissions a role here can include, with what you can give', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->get('/api/v1/access/permissions')
        ->assertOk()
        ->assertJsonPath('data.0.module', 'access')
        ->assertJsonPath('data.0.label', 'Roles and users')
        ->assertJsonPath('data.0.permissions.0.name', 'access.impersonation.view')
        ->assertJsonPath('data.0.permissions.2.name', 'access.role.view')
        ->assertJsonPath('data.0.permissions.2.can_grant', true)
        ->assertJsonPath('data.0.permissions.1.sensitive', true);
});

it('creates, renames and deletes a school\'s own role', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $id = $browser->post('/api/v1/access/roles', ['name' => 'Data entry', 'description' => 'Office data entry', 'permissions' => ['access.role.view']])
        ->assertCreated()
        ->assertJsonPath('data.default', false)
        ->assertJsonPath('data.can_delete', true)
        ->json('data.id');

    $browser->post('/api/v1/access/roles', ['name' => 'DATA ENTRY', 'permissions' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('access.name_taken')]);

    $browser->put("/api/v1/access/roles/{$id}", ['name' => 'Office data entry', 'permissions' => [], 'requires_two_factor' => true])
        ->assertOk()
        ->assertJsonPath('data.name', 'Office data entry')
        ->assertJsonPath('data.permissions', [])
        ->assertJsonPath('data.requires_two_factor', true);

    $browser->delete("/api/v1/access/roles/{$id}")->assertNoContent();
    expect(Role::on('platform')->where('ulid', $id)->exists())->toBeFalse();
});

it('keeps default roles, roles someone holds, and the organization\'s roles', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->delete('/api/v1/access/roles/'.chennaiRole('librarian')->ulid)->assertForbidden();

    $groupAdmin = Role::on('platform')->where('template_key', 'group_admin')->where('organization_id', $this->trustA->id)->firstOrFail();
    $browser->put("/api/v1/access/roles/{$groupAdmin->ulid}", ['name' => 'Taken over', 'permissions' => []])->assertForbidden();

    $id = $browser->post('/api/v1/access/roles', ['name' => 'Coordinator', 'permissions' => []])->json('data.id');
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $member = $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $browser->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [$id]])->assertOk();
    $browser->delete("/api/v1/access/roles/{$id}")->assertForbidden();
});

it('cannot see or change another school\'s roles', function () {
    $madurai = Role::on('platform')->where('template_key', 'principal')->where('school_id', $this->madurai->id)->firstOrFail();
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get("/api/v1/access/roles/{$madurai->ulid}")->assertNotFound();
    $browser->put("/api/v1/access/roles/{$madurai->ulid}", ['name' => 'Gone', 'permissions' => []])->assertNotFound();
    $browser->delete("/api/v1/access/roles/{$madurai->ulid}")->assertNotFound();
});

it('gives roles to members, and the new permissions apply at once', function () {
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $member = $this->grant($teacher, MemberType::Staff, school: $this->chennai);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [chennaiRole('vice_principal')->ulid, chennaiRole('class_teacher')->ulid]])
        ->assertOk()
        ->assertJsonPath('data.name', 'Divya Krishnan')
        ->assertJsonCount(2, 'data.roles');

    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/me')->assertJsonPath('data.permissions', ['access.role.view', 'approvals.workflow.view', 'custom_fields.field.view', 'documents.template.view', 'guardians.own.view', 'guardians.profile.edit', 'guardians.profile.view', 'messaging.log.view', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.profile.view', 'school.structure.manage', 'school.structure.view', 'sequences.series.view', 'staff.allocation.manage', 'staff.directory.view', 'staff.profile.edit', 'staff.profile.view', 'students.basic.view', 'students.enrollment.edit', 'students.own.view', 'students.profile.edit', 'students.profile.view', 'students.registers.print', 'students.tc.view']);
});

it('lists the staff of this school with their roles', function () {
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->get('/api/v1/access/members')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Priya Raghavan')
        ->assertJsonPath('data.0.roles.0.name', 'School Admin');
});

it('refuses to give a permission the giver does not hold', function () {
    $browser = staffWith($this, ['access.role.manage']);

    $browser->post('/api/v1/access/roles', ['name' => 'Viewers', 'permissions' => ['access.role.view']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('permissions');
});

it('refuses to give or take away a role that allows more than the giver can do', function () {
    $browser = staffWith($this, ['access.role.manage']);
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $member = $this->grant($teacher, MemberType::Staff, school: $this->chennai);

    $browser->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [chennaiRole('vice_principal')->ulid]])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['roles' => __('access.cannot_assign', ['role' => 'Vice Principal'])]);

    // Taking Priya's School Admin role away is refused for the same reason.
    $priya = $this->membershipOf($this->priya, $this->chennai, MemberType::Staff);
    $browser->put("/api/v1/access/members/{$priya->ulid}/roles", ['roles' => []])->assertStatus(422);
});

it('refuses a role from another scope', function () {
    $member = $this->membershipOf($this->priya, $this->chennai, MemberType::Staff);
    $groupAdmin = Role::on('platform')->where('template_key', 'group_admin')->where('organization_id', $this->trustA->id)->firstOrFail();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [chennaiRole('school_admin')->ulid, $groupAdmin->ulid]])
        ->assertStatus(422);
});

it('never leaves a school without someone who can manage roles', function () {
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya = $this->membershipOf($this->priya, $this->chennai, MemberType::Staff);

    $browser->put("/api/v1/access/members/{$priya->ulid}/roles", ['roles' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['roles' => __('access.last_manager')]);

    $browser->put('/api/v1/access/roles/'.chennaiRole('school_admin')->ulid, ['name' => 'School Admin', 'permissions' => ['access.role.view']])
        ->assertStatus(422)->assertJsonValidationErrors(['permissions' => __('access.last_manager')]);

    expect(chennaiRole('school_admin')->permissionNames())->toBe(['access.impersonation.view', 'access.role.manage', 'access.role.view', 'approvals.workflow.edit', 'approvals.workflow.view', 'audit.log.view', 'custom_fields.field.manage', 'custom_fields.field.view', 'data.export.personal', 'documents.template.edit', 'documents.template.view', 'fees.concession.request', 'fees.concession.view', 'fees.plan.view', 'fees.setup.view', 'guardians.link.end', 'guardians.own.view', 'guardians.profile.create', 'guardians.profile.edit', 'guardians.profile.view', 'imports.batch.run', 'messaging.log.view', 'messaging.template.edit', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.manage', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.module.manage', 'school.module.view', 'school.profile.edit', 'school.profile.view', 'school.structure.archive', 'school.structure.manage', 'school.structure.view', 'sequences.series.edit', 'sequences.series.view', 'staff.allocation.manage', 'staff.department.manage', 'staff.directory.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.profile.view', 'staff.sensitive_field.view', 'students.aadhaar.view_full', 'students.basic.view', 'students.enrollment.edit', 'students.leaving.manage', 'students.own.view', 'students.profile.create', 'students.profile.edit', 'students.profile.view', 'students.promotion.manage', 'students.registers.print', 'students.sensitive_field.view', 'students.tc.view']);

    // With a second manager, the first may step down.
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $member = $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    app(AssignRoles::class)->handle($member, ['principal']);
    $browser->put("/api/v1/access/members/{$priya->ulid}/roles", ['roles' => []])->assertOk();
});

it('manages organization roles on the organization address', function () {
    $this->addOrganizationHost($this->trustA);
    $this->giveRoles($this->lakshmi, $this->trustA, ['group_admin']);
    $browser = $this->signIn('sri-vidya-trust.vidyamesh.localhost', 'lakshmi@srividya.example');

    $roles = collect($browser->get('/api/v1/access/roles')->assertOk()->json('data'));
    $chairman = $roles->firstWhere('name', 'Chairman / Trustee');
    expect($chairman['can_edit'])->toBeTrue();

    $browser->get('/api/v1/access/members')->assertOk()->assertJsonPath('data.0.name', 'Lakshmi Narayanan');
    $browser->put("/api/v1/access/roles/{$chairman['id']}", ['name' => 'Trustee', 'permissions' => ['access.role.view']])->assertOk();
});

it('does not offer role management on the admin address', function () {
    $this->giveTwoFactor($this->meena);
    app(AssignRoles::class)->handle($this->membershipOf($this->meena), ['super_admin']);
    $secret = $this->meena->fresh()->two_factor_secret;

    $browser = $this->browser(self::HOST_ADMIN);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'meena@vidyamesh.example', 'password' => self::PASSWORD])->json('challenge');
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)]);

    $browser->get('/api/v1/access/roles')->assertNotFound();
});
