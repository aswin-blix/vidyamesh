<?php

use App\Platform\Access\ActiveMembership;
use App\Platform\Access\Models\Role;
use App\Platform\Access\PermissionResolver;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Identity\Enums\MemberType;

beforeEach(fn () => $this->seedPeople());

it('tells the screen what the person may do in this school', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->get('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.permissions', ['access.impersonation.view', 'access.role.manage', 'access.role.view', 'approvals.workflow.edit', 'approvals.workflow.view', 'audit.log.view', 'custom_fields.field.manage', 'custom_fields.field.view', 'data.export.personal', 'documents.template.edit', 'documents.template.view', 'guardians.link.end', 'guardians.own.view', 'guardians.profile.create', 'guardians.profile.edit', 'guardians.profile.view', 'imports.batch.run', 'messaging.log.view', 'messaging.template.edit', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.manage', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.module.manage', 'school.module.view', 'school.profile.edit', 'school.profile.view', 'school.structure.archive', 'school.structure.manage', 'school.structure.view', 'sequences.series.edit', 'sequences.series.view', 'staff.allocation.manage', 'staff.department.manage', 'staff.directory.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.profile.view', 'staff.sensitive_field.view', 'students.basic.view', 'students.enrollment.edit', 'students.leaving.manage', 'students.own.view', 'students.profile.create', 'students.profile.edit', 'students.profile.view', 'students.promotion.manage', 'students.registers.print', 'students.sensitive_field.view', 'students.tc.view'])
        ->assertJsonPath('data.two_factor_required', false);
});

it('gives no permissions to a member whose roles grant none', function () {
    $this->giveRoles($this->priya, $this->chennai, ['hostel_warden']);

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get('/api/v1/me')->assertJsonPath('data.permissions', []);
    $browser->get('/api/v1/access/roles')->assertForbidden();
});

it('applies a school role only in its own school', function () {
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    $this->signIn(self::HOST_MADURAI, 'priya@srividya.example')
        ->get('/api/v1/me')
        ->assertJsonPath('data.permissions', []);
});

it('applies organization roles inside every school of the organization', function () {
    $this->giveRoles($this->lakshmi, $this->trustA, ['chairman']);
    $membership = $this->membershipOf($this->lakshmi, $this->trustA);

    $permissions = $this->inSchool($this->madurai, function () use ($membership) {
        app(ActiveMembership::class)->set($membership);

        return app(PermissionResolver::class)->permissions();
    });

    expect($permissions)->toBe(['access.role.view', 'accounting.books.view', 'audit.log.view', 'billing.subscription.view', 'school.legal_entity.view']);
});

it('adds the person\'s organization roles to their school roles', function () {
    $this->grant($this->lakshmi, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->lakshmi, $this->trustA, ['chairman']);
    $staff = $this->membershipOf($this->lakshmi, $this->chennai, MemberType::Staff);

    $permissions = $this->inSchool($this->chennai, function () use ($staff) {
        app(ActiveMembership::class)->set($staff);

        return app(PermissionResolver::class)->permissions();
    });

    expect($permissions)->toBe(['access.role.view', 'accounting.books.view', 'audit.log.view', 'billing.subscription.view', 'school.legal_entity.view']);
});

it('does not let a teacher\'s permissions follow them while they act as a parent', function () {
    $this->grant($this->priya, MemberType::Guardian, school: $this->chennai);
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $guardian = $this->membershipOf($this->priya, $this->chennai, MemberType::Guardian);

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $browser->post('/api/v1/auth/switch', ['membership' => $guardian->ulid])
        ->assertOk()
        ->assertJsonPath('data.permissions', []);

    $browser->get('/api/v1/access/roles')->assertForbidden();
});

it('gives platform staff their platform roles on the admin address', function () {
    $this->giveTwoFactor($this->meena);
    app(AssignRoles::class)->handle($this->membershipOf($this->meena), ['super_admin']);

    $secret = $this->meena->fresh()->two_factor_secret;
    $browser = $this->browser(self::HOST_ADMIN);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'meena@vidyamesh.example', 'password' => self::PASSWORD])->json('challenge');
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])
        ->assertOk()
        ->assertJsonPath('data.permissions', ['access.role.manage', 'access.role.view', 'audit.log.view', 'platform.impersonation.start', 'platform.implementation.manage', 'platform.implementation.view', 'platform.organization.manage', 'platform.organization.view', 'platform.plan.manage', 'platform.plan.view', 'platform.signup.approve', 'platform.signup.view', 'platform.subscription.manage', 'platform.subscription.view']);
});

it('makes a member set up two-step sign-in when the school requires it for their role', function () {
    $membership = $this->giveRoles($this->priya, $this->chennai, ['accountant']);
    Role::on('platform')->where('template_key', 'accountant')->where('school_id', $this->chennai->id)->update(['requires_two_factor' => true]);

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    // Personal and setup routes still work, so they can turn it on.
    $browser->get('/api/v1/me')->assertOk()->assertJsonPath('data.two_factor_required', true);
    $browser->post('/api/v1/auth/switch', ['membership' => $membership->ulid])
        ->assertForbidden()
        ->assertJsonPath('message', __('auth.two_factor_required_by_role'));

    // With two-step sign-in on, and passed at sign-in, the school opens.
    $secret = $this->giveTwoFactor($this->priya);
    $again = $this->browser(self::HOST_CHENNAI);
    $challenge = $again->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');
    $again->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertOk();
    $again->post('/api/v1/auth/switch', ['membership' => $membership->ulid])->assertOk();
});

it('does not let a member turn off two-step sign-in while their role requires it', function () {
    $this->giveRoles($this->priya, $this->chennai, ['accountant']);
    Role::on('platform')->where('template_key', 'accountant')->where('school_id', $this->chennai->id)->update(['requires_two_factor' => true]);
    $secret = $this->giveTwoFactor($this->priya);

    $browser = $this->browser(self::HOST_CHENNAI);
    $challenge = $browser->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])->json('challenge');
    $browser->post('/api/v1/auth/two-factor', ['challenge' => $challenge, 'code' => $this->totp($secret)])->assertOk();

    $browser->post('/api/v1/auth/2fa/disable', ['password' => self::PASSWORD])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['password' => __('auth.two_factor_required')]);
});
