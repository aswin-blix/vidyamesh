<?php

use App\Platform\Access\PermissionRegistry;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Console\Domains\DnsLookup;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Browser;
use Tests\Support\FakeDns;

/*
| Support sessions: Vidyamesh staff signed in as a school user (decision 76).
*/

beforeEach(function () {
    $this->seedPeople();
    app()->instance(DnsLookup::class, new FakeDns);
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** Starts a session as Priya at Chennai from the console; returns the link's token and the session's ID. */
function startAsPriya(string $school, Browser $console, int $minutes = 30): array
{
    $priya = collect($console->get("/api/v1/platform/schools/{$school}/people")->assertOk()->json('data'))
        ->firstWhere('name', 'Priya Raghavan');

    $started = $console->post('/api/v1/platform/impersonations', [
        'school' => $school,
        'membership' => $priya['membership'],
        'reason' => 'Fee receipt shows the wrong school name (ticket 1042)',
        'minutes' => $minutes,
    ])->assertCreated();

    expect($started->json('data.url'))->toStartWith('http://sri-vidya-chennai.vidyamesh.localhost/auth/impersonate?token=');
    parse_str((string) parse_url($started->json('data.url'), PHP_URL_QUERY), $query);

    return [$query['token'], $started->json('data.id')];
}

function auditOf(string $event)
{
    return DB::connection('owner')->table('audit_logs')->where('event', $event)->orderBy('id')->get();
}

it('lists the people who can enter the school, never platform staff', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    $people = collect($meena->get("/api/v1/platform/schools/{$this->chennai->ulid}/people")->assertOk()->json('data'));

    expect($people->pluck('name')->all())->toBe(['Lakshmi Narayanan', 'Priya Raghavan', 'Ramesh Kumar'])
        ->and($people->firstWhere('name', 'Priya Raghavan')['roles'])->toBe(['School Admin'])
        ->and($people->firstWhere('name', 'Lakshmi Narayanan')['type'])->toBe('organization');
});

it('signs in as the person with a banner, records both people on every change, and logs the start in both audit logs', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    [$token] = startAsPriya($this->chennai->ulid, $meena);

    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk()
        ->assertJsonPath('data.name', 'Priya Raghavan')
        ->assertJsonPath('data.impersonation.by', 'Meena Iyer')
        ->assertJsonPath('data.impersonation.reason', 'Fee receipt shows the wrong school name (ticket 1042)');

    $me = $school->get('/api/v1/me')->assertOk();
    expect($me->json('data.memberships'))->toHaveCount(1)
        ->and($me->json('data.permissions'))->toContain('access.role.manage');

    // Her last sign-in is hers; the device carries the staff member's name, so she can see it.
    expect(DB::connection('owner')->table('users')->where('id', $this->priya->id)->value('last_login_at'))->toBeNull();
    expect(DB::connection('owner')->table('user_devices')->where('user_id', $this->priya->id)->value('name'))->toBe('Vidyamesh support: Meena Iyer');
    expect(DB::connection('owner')->table('login_events')->where('user_id', $this->priya->id)->value('event'))->toBe('impersonated');

    // What support changes is recorded with both people.
    $school->post('/api/v1/access/roles', ['name' => 'Exam Cell', 'permissions' => ['access.role.view']])->assertCreated();
    $entry = auditOf('role.created')->last();
    expect($entry->user_id)->toBe($this->priya->id)->and($entry->impersonator_id)->toBe($this->meena->id);

    $started = auditOf('impersonation.started');
    expect($started)->toHaveCount(2)
        ->and($started[0]->school_id)->toBeNull()
        ->and($started[0]->user_id)->toBe($this->meena->id)
        ->and($started[1]->school_id)->toBe($this->chennai->id)
        ->and($started[1]->impersonator_id)->toBe($this->meena->id)
        ->and($started[1]->reason)->toBe('Fee receipt shows the wrong school name (ticket 1042)');
});

it('refuses password, two-step sign-in, device and school changes, approvals and sensitive fields during a session', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();

    $school->put('/api/v1/auth/password', ['current_password' => self::PASSWORD, 'password' => 'Another-Pass-2027', 'password_confirmation' => 'Another-Pass-2027'])->assertForbidden();
    $school->post('/api/v1/auth/2fa/enable', ['password' => self::PASSWORD])->assertForbidden();
    $school->delete('/api/v1/auth/devices/others')->assertForbidden();
    $school->post('/api/v1/auth/switch', ['membership' => str_repeat('A', 26)])->assertForbidden();
    $school->post('/api/v1/auth/handoff', ['membership' => str_repeat('A', 26)])->assertForbidden();

    $impersonated = TenantContext::school($this->chennai->organization_id, $this->chennai->id)->withUser($this->priya->id, $this->meena->id);
    expect(fn () => app(Tenancy::class)->run($impersonated, fn () => app(Approvals::class)->reject(new ApprovalRequest, $this->priya->id, 'No')))
        ->toThrow(HttpException::class);
    expect(app(Tenancy::class)->run($impersonated, fn () => app(CustomFields::class)->maySeeSensitive('student')))->toBeFalse();
});

it('leaves out permissions declared as not for support sessions', function () {
    // A permission like a future fee collection one: the audit log's, declared not for support sessions.
    $file = tempnam(sys_get_temp_dir(), 'permissions').'.php';
    file_put_contents($file, "<?php return ['audit.log.view' => ['levels' => ['platform', 'organization', 'school'], 'impersonation' => false]];");
    $files = array_values(array_filter((new PermissionRegistry)->files(), fn ($f) => ! str_ends_with($f, 'Audit/permissions.php')));
    app()->instance(PermissionRegistry::class, new PermissionRegistry([...$files, $file]));

    $own = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $own->get('/api/v1/audit-logs')->assertOk();

    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();

    expect($school->get('/api/v1/me')->json('data.permissions'))->not->toContain('audit.log.view');
    $school->get('/api/v1/audit-logs')->assertForbidden();
    unlink($file);
});

it('ends with Exit, with sign-out, from the console, and when the time is up', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    [$token, $id] = startAsPriya($this->chennai->ulid, $meena);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();
    $school->post('/api/v1/auth/impersonation/exit')->assertOk()->assertJsonPath('url', 'http://admin.vidyamesh.localhost/console/support-sessions');
    $school->get('/api/v1/me')->assertUnauthorized();
    expect(DB::connection('owner')->table('impersonations')->where('ulid', $id)->value('end_reason'))->toBe('exit');

    [$token, $id] = startAsPriya($this->chennai->ulid, $meena);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();
    $school->post('/api/v1/auth/logout')->assertOk();
    expect(DB::connection('owner')->table('impersonations')->where('ulid', $id)->value('end_reason'))->toBe('sign_out');

    [$token, $id] = startAsPriya($this->chennai->ulid, $meena);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();
    $meena->delete("/api/v1/platform/impersonations/{$id}")->assertOk()->assertJsonPath('data.running', false)->assertJsonPath('data.end_reason', 'console');
    $school->get('/api/v1/me')->assertUnauthorized();

    [$token, $id] = startAsPriya($this->chennai->ulid, $meena, 15);
    $school = $this->browser(self::HOST_CHENNAI);
    $school->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();
    $this->travel(16)->minutes();
    $school->get('/api/v1/me')->assertUnauthorized();
    expect(DB::connection('owner')->table('impersonations')->where('ulid', $id)->value('end_reason'))->toBe('expired');

    // Every device the sessions used is signed out; every end is in both logs.
    expect(DB::connection('owner')->table('user_devices')->where('user_id', $this->priya->id)->whereNull('revoked_at')->count())->toBe(0);
    expect(auditOf('impersonation.ended'))->toHaveCount(8);
});

it('accepts the link once, only on the school it was made for, and within a minute', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);

    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $this->browser(self::HOST_MADURAI)->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertStatus(422);
    // The wrong address used it up.
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertStatus(422);

    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $this->browser(self::HOST_CHENNAI, '10.0.0.9')->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertStatus(422);

    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $this->travel(61)->seconds();
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertStatus(422);
});

it('refuses someone outside the school, a time over an hour, and a missing reason', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    $arun = $this->membershipOf($this->arun, $this->coimbatore);
    $priya = $this->membershipOf($this->priya, $this->chennai);
    $url = '/api/v1/platform/impersonations';

    $meena->post($url, ['school' => $this->chennai->ulid, 'membership' => $arun->ulid, 'reason' => 'Checking the timetable screen', 'minutes' => 30])
        ->assertStatus(422)->assertJsonValidationErrors('membership');
    $meena->post($url, ['school' => $this->chennai->ulid, 'membership' => $priya->ulid, 'reason' => 'Checking the timetable screen', 'minutes' => 90])
        ->assertStatus(422)->assertJsonValidationErrors('minutes');
    $meena->post($url, ['school' => $this->chennai->ulid, 'membership' => $priya->ulid, 'reason' => 'help', 'minutes' => 30])
        ->assertStatus(422)->assertJsonValidationErrors('reason');
    expect(Impersonation::on('platform')->count())->toBe(0);
});

it('lets only Super Admin and Platform Support sign in as someone', function () {
    $finance = $this->signInToConsole($this->meena, ['platform_finance']);
    $finance->get("/api/v1/platform/schools/{$this->chennai->ulid}/people")->assertForbidden();
    $finance->get('/api/v1/platform/impersonations')->assertForbidden();

    $this->switchConsoleRole($this->membershipOf($this->meena), 'platform_support');
    $finance->get("/api/v1/platform/schools/{$this->chennai->ulid}/people")->assertOk();
});

it('shows the school its own support sessions, to School Admin and Principal only', function () {
    $meena = $this->signInToConsole($this->meena, ['super_admin']);
    [$token] = startAsPriya($this->chennai->ulid, $meena);
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/impersonation/redeem', ['token' => $token])->assertOk();

    $own = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $list = $own->get('/api/v1/access/support-sessions')->assertOk();
    expect($list->json('data'))->toHaveCount(1)
        ->and($list->json('data.0'))->toMatchArray(['by' => 'Meena Iyer', 'as' => 'Priya Raghavan', 'running' => true, 'end_reason' => null]);

    // Madurai sees none of Chennai's.
    expect($this->inSchool($this->madurai, fn () => Impersonation::query()->count()))->toBe(0);

    // Someone without the permission is refused: the trust's administrator holds no school role here.
    $this->signIn(self::HOST_CHENNAI, 'lakshmi@srividya.example')->get('/api/v1/access/support-sessions')->assertForbidden();
});
