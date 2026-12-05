<?php

use App\Platform\Access\Models\Role;
use App\Platform\Audit\AuditLogger;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AuditedNote;

beforeEach(fn () => $this->seedPeople());

function entries(): array
{
    return AuditLog::on('owner')->orderBy('id')->get()->all();
}

it('writes an entry when an audited record is created, changed and deleted, with only what changed', function () {
    $this->inSchool($this->chennai, function () {
        $note = AuditedNote::query()->create(['body' => 'Fee due 15/06/2026']);
        $note->update(['body' => 'Fee due 30/06/2026']);
        $note->touch(); // no tracked field changed: no entry
        $note->delete();
    });

    $log = entries();
    expect(array_map(fn ($e) => $e->event, $log))->toBe(['probe_note.created', 'probe_note.updated', 'probe_note.deleted']);
    expect($log[0]->new_values)->toBe(['body' => 'Fee due 15/06/2026'])
        ->and($log[1]->old_values)->toBe(['body' => 'Fee due 15/06/2026'])
        ->and($log[1]->new_values)->toBe(['body' => 'Fee due 30/06/2026'])
        ->and($log[2]->old_values)->toBe(['body' => 'Fee due 30/06/2026'])
        ->and($log[0]->school_id)->toBe($this->chennai->id)
        ->and($log[0]->organization_id)->toBe($this->trustA->id);
});

it('records that a sensitive field changed, never its value', function () {
    $this->inSchool($this->chennai, function () {
        $note = (new AuditedNote)->withSensitive(['body']);
        $note->fill(['body' => '1234 5678 9012'])->save();
        $note->update(['body' => '9999 8888 7777']);
    });

    $raw = DB::connection('owner')->select('select old_values::text as old, new_values::text as new from audit_logs');
    expect(json_encode($raw))->not->toContain('1234')->not->toContain('9999');
    expect(entries()[1]->new_values)->toBe(['body' => AuditLogger::HIDDEN]);
});

it('records the reason given for an action', function () {
    $this->inSchool($this->chennai, function () {
        app(AuditLogger::class)->because('Entered against the wrong student', function () {
            AuditedNote::query()->create(['body' => 'Correction']);
        });
        AuditedNote::query()->create(['body' => 'No reason here']);
    });

    expect(entries()[0]->reason)->toBe('Entered against the wrong student')
        ->and(entries()[1]->reason)->toBeNull();
});

it('writes nothing outside a tenant context', function () {
    expect(app(AuditLogger::class)->record('test.event'))->toBeNull();
    expect(entries())->toBe([]);
});

it('never lets the application change or remove an entry', function () {
    $this->inSchool($this->chennai, fn () => app(AuditLogger::class)->record('test.event'));

    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::connection('tenant')->update('update audit_logs set event = ?', ['forged']))->toThrow(QueryException::class);
    });
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::connection('tenant')->delete('delete from audit_logs'))->toThrow(QueryException::class);
    });

    expect(entries()[0]->event)->toBe('test.event');
});

it('keeps each school to its own entries; the organization sees all its schools', function () {
    $this->inSchool($this->chennai, fn () => app(AuditLogger::class)->record('chennai.event'));
    $this->inSchool($this->madurai, fn () => app(AuditLogger::class)->record('madurai.event'));
    $this->inSchool($this->coimbatore, fn () => app(AuditLogger::class)->record('coimbatore.event'));
    $this->inOrganization($this->trustA, fn () => app(AuditLogger::class)->record('trust.event'));

    $seen = fn () => AuditLog::query()->orderBy('id')->pluck('event')->all();

    expect($this->inSchool($this->chennai, $seen))->toBe(['chennai.event']);
    expect($this->inSchool($this->coimbatore, $seen))->toBe(['coimbatore.event']);
    expect($this->inOrganization($this->trustA, $seen))->toBe(['chennai.event', 'madurai.event', 'trust.event']);
    expect($this->inOrganization($this->trustB, $seen))->toBe(['coimbatore.event']);
});

it('refuses an entry written into another school', function () {
    $this->inSchool($this->chennai, function () {
        expect(fn () => AuditLog::query()->create([
            'organization_id' => $this->trustB->id,
            'school_id' => $this->coimbatore->id,
            'event' => 'forged.event',
            'occurred_at' => now(),
        ]))->toThrow(QueryException::class);
    });
});

it('logs a role change with what changed, who did it, from where, and the request ID', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $id = $browser->post('/api/v1/access/roles', ['name' => 'Fee Clerk', 'permissions' => ['access.role.view']], ['X-Request-Id' => 'req-create-0001'])
        ->assertCreated()->json('data.id');
    $browser->put("/api/v1/access/roles/{$id}", ['name' => 'Fee Clerk', 'description' => 'Counter 2', 'permissions' => []])->assertOk();
    $browser->delete("/api/v1/access/roles/{$id}")->assertNoContent();

    $log = entries();
    expect(array_map(fn ($e) => $e->event, $log))->toBe(['role.created', 'role.updated', 'role.deleted']);
    expect($log[0]->user_id)->toBe($this->priya->id)
        ->and($log[0]->request_id)->toBe('req-create-0001')
        ->and($log[0]->ip)->not->toBeNull()
        ->and($log[0]->subject_label)->toBe('Fee Clerk')
        ->and($log[1]->old_values)->toBe(['description' => null, 'permissions' => ['access.role.view']])
        ->and($log[1]->new_values)->toBe(['description' => 'Counter 2', 'permissions' => []]);
});

it('logs a change to the roles a person holds, and nothing when nothing changes', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $divya = $this->makeUser('Divya Krishnan', '9840011111');
    $member = $this->grant($divya, MemberType::Staff, school: $this->chennai);
    $teacher = Role::on('owner')->where('school_id', $this->chennai->id)->where('template_key', 'class_teacher')->value('ulid');

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $browser->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [$teacher]])->assertOk();
    $browser->put("/api/v1/access/members/{$member->ulid}/roles", ['roles' => [$teacher]])->assertOk();

    $log = entries();
    expect($log)->toHaveCount(1);
    expect($log[0]->event)->toBe('member.roles_changed')
        ->and($log[0]->subject_label)->toBe('Divya Krishnan')
        ->and($log[0]->old_values)->toBe(['roles' => []])
        ->and($log[0]->new_values)->toBe(['roles' => ['Class Teacher']]);
});

it('lets a school admin search the log by event, person, record and day', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = $browser->post('/api/v1/access/roles', ['name' => 'Fee Clerk', 'permissions' => []])->json('data.id');
    $browser->put("/api/v1/access/roles/{$id}", ['name' => 'Fee Counter', 'permissions' => []]);

    $browser->get('/api/v1/audit-logs')->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.event', 'role.updated')
        ->assertJsonPath('data.0.user.name', 'Priya Raghavan');

    expect($browser->get('/api/v1/audit-logs?event=role.created')->json('meta.total'))->toBe(1);
    expect($browser->get('/api/v1/audit-logs?event=role')->json('meta.total'))->toBe(2);
    expect($browser->get("/api/v1/audit-logs?user={$this->priya->ulid}")->json('meta.total'))->toBe(2);
    expect($browser->get("/api/v1/audit-logs?subject_type=role&subject={$id}")->json('meta.total'))->toBe(2);

    $today = now('Asia/Kolkata')->toDateString();
    $yesterday = now('Asia/Kolkata')->subDay()->toDateString();
    expect($browser->get("/api/v1/audit-logs?from={$today}&to={$today}")->json('meta.total'))->toBe(2);
    expect($browser->get("/api/v1/audit-logs?to={$yesterday}")->json('meta.total'))->toBe(0);

    $browser->get('/api/v1/audit-logs/people')->assertOk()->assertJsonPath('data.0.name', 'Priya Raghavan');
    $browser->get('/api/v1/audit-logs?event=DROP TABLE')->assertStatus(422);
});

it('keeps the log from people whose role does not include it', function () {
    $this->giveRoles($this->priya, $this->chennai, ['class_teacher']);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/audit-logs')->assertForbidden();
});

it('never shows one school the log of another, even when asked for its record', function () {
    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    $chennai = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $id = $chennai->post('/api/v1/access/roles', ['name' => 'Fee Clerk', 'permissions' => []])->json('data.id');

    $this->signIn(self::HOST_COIMBATORE, '9988776655')
        ->get("/api/v1/audit-logs?subject_type=role&subject={$id}")
        ->assertOk()->assertJsonPath('meta.total', 0);
});
