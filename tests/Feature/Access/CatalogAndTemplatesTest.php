<?php

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Access\RoleTemplates;
use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Models\AccessScope;

beforeEach(fn () => $this->seedPeople());

function scopeOf(string $level, ?int $organizationId = null, ?int $schoolId = null): AccessScope
{
    return AccessScope::on('platform')->where('level', $level)
        ->where('organization_id', $organizationId)->where('school_id', $schoolId)->firstOrFail();
}

function rolesIn(AccessScope $scope): array
{
    return Role::on('platform')->where('access_scope_id', $scope->id)->pluck('template_key')->filter()->sort()->values()->all();
}

it('labels every permission, and names each one module.resource.action', function () {
    foreach (array_keys(app(PermissionRegistry::class)->all()) as $name) {
        expect($name)->toMatch('/^[a-z_]+\.[a-z_]+\.[a-z_]+$/');
        expect(__("permissions.{$name}"))->not->toBe("permissions.{$name}", "{$name} has no label in lang/en/permissions.php");
        expect(__('permissions.modules.'.explode('.', $name)[0]))->not->toStartWith('permissions.modules.');
    }
});

it('lists every default role of the specification, each granting only registered permissions', function () {
    $templates = app(RoleTemplates::class)->all();

    // Specification section 4.3 and document 08, section 6 (Auditor).
    expect(array_keys($templates))->toEqualCanonicalizing([
        'super_admin', 'platform_support', 'platform_finance', 'channel_partner',
        'chairman', 'group_admin',
        'principal', 'vice_principal', 'school_admin', 'academic_coordinator',
        'class_teacher', 'subject_teacher', 'exam_controller', 'librarian', 'counselor',
        'accountant', 'cashier', 'auditor',
        'receptionist', 'admission_counselor', 'transport_manager', 'bus_conductor', 'hostel_warden',
        'store_manager', 'nurse', 'gate_security', 'hr_manager',
        'parent', 'student', 'alumni',
    ]);
});

it('keeps the permission catalogue in step with the code, and is safe to run again', function () {
    expect(Permission::on('platform')->pluck('name')->sort()->values()->all())
        ->toBe(array_keys(app(PermissionRegistry::class)->all()));

    // A permission the code no longer defines is taken out of every role.
    $stray = Permission::on('platform')->create(['name' => 'old.thing.view', 'module' => 'old', 'levels' => ['school']]);
    Role::on('platform')->where('template_key', 'principal')->firstOrFail()->permissions()->attach($stray->id);

    $result = app(SyncAccessCatalog::class)->handle();

    expect($result['removed'])->toBe(1)
        ->and($result['roles_added'])->toBe(0)
        ->and(Permission::on('platform')->where('name', 'old.thing.view')->exists())->toBeFalse();
});

it('gives every new school, organization, and the platform its own copy of the default roles', function () {
    $templates = app(RoleTemplates::class);
    $keys = fn (ScopeLevel $level) => collect($templates->forLevel($level))->keys()->sort()->values()->all();

    expect(rolesIn(scopeOf('school', $this->chennai->organization_id, $this->chennai->id)))->toBe($keys(ScopeLevel::School))
        ->and(rolesIn(scopeOf('school', $this->madurai->organization_id, $this->madurai->id)))->toBe($keys(ScopeLevel::School))
        ->and(rolesIn(scopeOf('organization', $this->trustA->id)))->toBe($keys(ScopeLevel::Organization))
        ->and(rolesIn(scopeOf('platform')))->toBe($keys(ScopeLevel::Platform));

    $principal = Role::on('platform')->where('template_key', 'principal')->where('school_id', $this->chennai->id)->firstOrFail();
    expect($principal->permissionNames())->toBe(['access.impersonation.view', 'access.role.manage', 'access.role.view', 'accounting.books.view', 'approvals.workflow.edit', 'approvals.workflow.view', 'audit.log.view', 'custom_fields.field.manage', 'custom_fields.field.view', 'data.export.personal', 'documents.template.edit', 'documents.template.view', 'fees.cheque.view', 'fees.closing.view', 'fees.concession.view', 'fees.plan.view', 'fees.receipt.view', 'fees.setup.view', 'guardians.own.view', 'guardians.profile.create', 'guardians.profile.edit', 'guardians.profile.view', 'imports.batch.run', 'messaging.log.view', 'messaging.template.edit', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.close', 'school.academic_year.manage', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.module.manage', 'school.module.view', 'school.profile.edit', 'school.profile.view', 'school.structure.archive', 'school.structure.manage', 'school.structure.view', 'sequences.series.edit', 'sequences.series.view', 'staff.allocation.manage', 'staff.bank.view', 'staff.department.manage', 'staff.directory.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.profile.view', 'staff.sensitive_field.view', 'students.basic.view', 'students.enrollment.edit', 'students.leaving.manage', 'students.medical.edit', 'students.medical.view', 'students.own.view', 'students.profile.create', 'students.profile.edit', 'students.profile.view', 'students.promotion.manage', 'students.registers.print', 'students.sensitive_field.view', 'students.tc.view']);
});

it('brings an unedited copy up to date when its template changes, and leaves an edited one alone', function () {
    $copy = fn (int $schoolId) => Role::on('platform')->where('template_key', 'vice_principal')->where('school_id', $schoolId)->firstOrFail();

    // Chennai's copy was made from an older template with no permissions, and never edited.
    $old = $copy($this->chennai->id);
    $old->permissions()->detach();
    $old->forceFill(['template_hash' => RoleTemplates::hash([])])->save();

    // Madurai edited its copy: its permissions no longer match the template it was made from.
    $edited = $copy($this->madurai->id);
    $edited->permissions()->detach();
    $edited->forceFill(['template_hash' => RoleTemplates::hash(['access.role.manage'])])->save();

    $result = app(SyncAccessCatalog::class)->handle();

    expect($result['roles_updated'])->toBe(1)
        ->and($copy($this->chennai->id)->permissionNames())->toBe(['access.role.view', 'approvals.workflow.view', 'custom_fields.field.view', 'documents.template.view', 'fees.concession.view', 'fees.plan.view', 'fees.setup.view', 'guardians.own.view', 'guardians.profile.edit', 'guardians.profile.view', 'messaging.log.view', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.profile.view', 'school.structure.manage', 'school.structure.view', 'sequences.series.view', 'staff.allocation.manage', 'staff.directory.view', 'staff.profile.edit', 'staff.profile.view', 'students.basic.view', 'students.enrollment.edit', 'students.own.view', 'students.profile.edit', 'students.profile.view', 'students.registers.print', 'students.tc.view'])
        ->and($copy($this->madurai->id)->permissionNames())->toBe([]);
});

it('keeps a school\'s own role whose name a template later uses', function () {
    $scope = scopeOf('school', $this->chennai->organization_id, $this->chennai->id);
    Role::on('platform')->where('access_scope_id', $scope->id)->where('template_key', 'alumni')->delete();
    Role::on('platform')->create(['access_scope_id' => $scope->id, 'name' => 'Alumni', 'description' => 'Our own']);

    app(SyncAccessCatalog::class)->handle();

    expect(Role::on('platform')->where('access_scope_id', $scope->id)->where('template_key', 'alumni')->value('name'))->toBe('Alumni (2)');
});

it('gives guardians the parent role with their membership', function () {
    $roles = $this->membershipOf($this->ramesh, $this->chennai)->roles()->pluck('template_key')->all();

    expect($roles)->toBe(['parent']);
    expect($this->membershipOf($this->priya, $this->chennai, MemberType::Staff)->roles()->count())->toBe(0);
});
