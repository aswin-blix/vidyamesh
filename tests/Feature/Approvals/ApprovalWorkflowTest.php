<?php

use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\NoteApprovalHandler;
use Tests\Support\ProbeNote;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    $this->karthik = $this->makeUser('Karthik Subramanian', '9840012345');
    $this->grant($this->karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->karthik, $this->chennai, ['accountant']);

    $this->divya = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($this->divya, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->divya, $this->chennai, ['principal']);

    $this->senthil = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($this->senthil, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->senthil, $this->chennai, ['class_teacher']);

    // Like "Refund" in document 08: the Accountant always; the Principal too from ₹10,000.
    Approvals::define(new WorkflowDefinition('test.refund', 'Refund', NoteApprovalHandler::class, [
        new StepDefinition('accountant', escalateAfterHours: 24, escalateTo: 'principal'),
        new StepDefinition('principal', minAmount: '10000.00'),
    ], minAmount: '500.00'));
});

/** Run as a person in a school, as a module's controller would. */
function asPerson(User $user, School $school, Closure $callback): mixed
{
    return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id)->withUser($user->id), $callback);
}

/** Priya asks for a refund of $amount; returns the note and the request's ID. */
function askRefund(User $requester, School $school, string $amount, string $body = 'Refund for Kavya Murugan'): array
{
    return asPerson($requester, $school, function () use ($amount, $body) {
        $note = ProbeNote::query()->create(['body' => $body]);
        $request = app(Approvals::class)->request('test.refund', $note, "Refund ₹{$amount} to Kavya Murugan", ['amount' => $amount, 'mode' => 'neft'], $amount);

        return [$note, $request->ulid];
    });
}

function noteBody(ProbeNote $note): string
{
    return (string) DB::connection('owner')->table('probe_notes')->where('id', $note->id)->value('body');
}

function decisions(string $ulid): array
{
    $id = DB::connection('owner')->table('approval_requests')->where('ulid', $ulid)->value('id');

    return DB::connection('owner')->table('approval_actions')->where('approval_request_id', $id)->orderBy('id')->pluck('decision')->all();
}

it('approves at once below the threshold, and still records it', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '450.00');

    expect(noteBody($note))->toBe('approved')
        ->and(decisions($id))->toBe(['auto_approved'])
        ->and(DB::connection('owner')->table('approval_requests')->where('ulid', $id)->value('status'))->toBe('approved')
        ->and(AuditLog::on('owner')->where('event', 'approval.requested')->count())->toBe(1);
});

it('waits for the accountant, who sees it in their inbox, and never for the requester', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');

    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $karthik->get('/api/v1/approvals')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Refund ₹4650.00 to Kavya Murugan')
        ->assertJsonPath('data.0.amount', '4650.00')
        ->assertJsonPath('data.0.waiting_on.role', 'Accountant')
        ->assertJsonPath('data.0.can_act', true);

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/approvals')->assertJsonCount(0, 'data');
    $priya->get('/api/v1/approvals?box=mine')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_cancel', true);
    $priya->post("/api/v1/approvals/{$id}/approve")->assertStatus(422)->assertJsonValidationErrors(['approval' => __('approvals.own_request')]);

    // The principal is not on this step (below ₹10,000).
    $this->signIn(self::HOST_CHENNAI, '9840011111')->post("/api/v1/approvals/{$id}/approve")
        ->assertStatus(422)->assertJsonValidationErrors(['approval' => __('approvals.not_yours')]);

    $karthik->post("/api/v1/approvals/{$id}/approve", ['comment' => 'Cheque returned; NEFT is fine'])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved')
        ->assertJsonPath('data.payload.amount', '4650.00')
        ->assertJsonPath('data.payload.mode', 'neft')
        ->assertJsonPath('data.actions.0.by', 'Karthik Subramanian')
        ->assertJsonPath('data.actions.0.comment', 'Cheque returned; NEFT is fine');

    expect(noteBody($note))->toBe('approved');
    $karthik->get('/api/v1/approvals?box=decided')->assertJsonCount(1, 'data');
});

it('goes from the accountant to the principal from ₹10,000', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '15000.00');

    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/approve")
        ->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.waiting_on.role', 'Principal');
    expect(noteBody($note))->toBe('Refund for Kavya Murugan');

    $divya = $this->signIn(self::HOST_CHENNAI, '9840011111');
    $divya->get('/api/v1/approvals')->assertJsonCount(1, 'data');
    $divya->post("/api/v1/approvals/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

    expect(noteBody($note))->toBe('approved')->and(decisions($id))->toBe(['approved', 'approved']);
});

it('needs a reason to reject, and tells the module', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');
    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');

    $karthik->post("/api/v1/approvals/{$id}/reject")->assertStatus(422)->assertJsonValidationErrors('comment');
    $karthik->post("/api/v1/approvals/{$id}/reject", ['comment' => 'Fee was already adjusted'])->assertOk()->assertJsonPath('data.status', 'rejected');
    $karthik->post("/api/v1/approvals/{$id}/approve")->assertStatus(422)->assertJsonValidationErrors(['approval' => __('approvals.already_decided')]);

    expect(noteBody($note))->toBe('closed:rejected');
    expect(AuditLog::on('owner')->where('event', 'approval.rejected')->sole()->reason)->toBe('Fee was already adjusted');
});

it('refuses to approve a record that changed after the request', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');
    asPerson($this->priya, $this->chennai, fn () => ProbeNote::query()->whereKey($note->id)->update(['body' => 'Refund for someone else']));

    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/approve")
        ->assertStatus(409)
        ->assertJsonPath('message', __('approvals.out_of_date'))
        ->assertJsonPath('data.status', 'expired');

    expect(noteBody($note))->toBe('closed:expired')->and(decisions($id))->toBe(['expired']);
});

it('lets only the requester withdraw, and refuses a second request for the same record', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');

    asPerson($this->priya, $this->chennai, function () use ($note) {
        expect(fn () => app(Approvals::class)->request('test.refund', $note, 'Again', amount: '4650.00'))
            ->toThrow(ValidationException::class);
    });

    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/cancel")->assertStatus(422);
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post("/api/v1/approvals/{$id}/cancel")
        ->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect(noteBody($note))->toBe('closed:cancelled');
});

it('sends the request to the principal when nobody else holds the step\'s role', function () {
    // Priya is the only accountant: she cannot approve her own request.
    DB::connection('platform')->table('role_assignments')->where('membership_id', $this->membershipOf($this->karthik, $this->chennai)->id)->delete();
    $this->giveRoles($this->priya, $this->chennai, ['accountant']);

    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');

    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/approvals')
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.waiting_on.escalated_to', 'Principal');
    $this->signIn(self::HOST_CHENNAI, '9840011111')->post("/api/v1/approvals/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

    expect(decisions($id))->toBe(['escalated', 'approved'])
        ->and(AuditLog::on('owner')->where('event', 'approval.escalated')->sole()->new_values)->toBe(['step' => 1, 'reason' => 'no_approver']);
});

it('lets a stand-in decide while the approver is away, recorded as on their behalf', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');
    $senthil = $this->signIn(self::HOST_CHENNAI, '9840022222');
    $senthil->get('/api/v1/approvals')->assertJsonCount(0, 'data');

    $member = $this->membershipOf($this->senthil, $this->chennai);
    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $candidates = collect($karthik->get('/api/v1/approvals/delegations/candidates')->assertOk()->json('data'));
    expect($candidates->pluck('name')->all())->toBe(['Divya Krishnan', 'Priya Raghavan', 'Senthil Kumar']);
    $karthik->post('/api/v1/approvals/delegations', ['delegate' => $member->ulid, 'starts_on' => now('Asia/Kolkata')->addDay()->toDateString(), 'ends_on' => now('Asia/Kolkata')->addDays(3)->toDateString()])
        ->assertCreated();
    $senthil->get('/api/v1/approvals')->assertJsonCount(0, 'data'); // not yet

    $karthik->post('/api/v1/approvals/delegations', ['delegate' => $member->ulid, 'starts_on' => now('Asia/Kolkata')->toDateString(), 'ends_on' => now('Asia/Kolkata')->addDays(2)->toDateString(), 'reason' => 'On leave'])
        ->assertCreated()->assertJsonPath('data.delegate', 'Senthil Kumar');
    $senthil->get('/api/v1/approvals/delegations')->assertJsonCount(2, 'data')->assertJsonPath('data.0.given', false);
    $senthil->get('/api/v1/approvals')->assertJsonCount(1, 'data');
    $senthil->post("/api/v1/approvals/{$id}/approve")->assertOk()
        ->assertJsonPath('data.actions.0.by', 'Senthil Kumar')
        ->assertJsonPath('data.actions.0.on_behalf_of', 'Karthik Subramanian');

    // Refused: oneself, and someone who is not staff here.
    $karthik->post('/api/v1/approvals/delegations', ['delegate' => $this->membershipOf($this->karthik, $this->chennai)->ulid, 'starts_on' => '2026-12-05', 'ends_on' => '2026-12-06'])
        ->assertStatus(422)->assertJsonValidationErrors(['delegate' => __('approvals.delegate_self')]);
    $karthik->post('/api/v1/approvals/delegations', ['delegate' => $this->membershipOf($this->arun, $this->coimbatore)->ulid, 'starts_on' => '2026-12-05', 'ends_on' => '2026-12-06'])
        ->assertStatus(422)->assertJsonValidationErrors('delegate');
});

it('escalates a step nobody acted on in time', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00');
    // Staff sessions end after 2 idle hours, so each check signs in afresh.
    $this->travel(23)->hours();
    $this->artisan('approvals:escalate')->expectsOutput('Approval requests escalated: 0.');
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/approvals')->assertJsonCount(0, 'data');

    $this->travel(2)->hours();
    $this->artisan('approvals:escalate')->expectsOutput('Approval requests escalated: 1.');
    $this->signIn(self::HOST_CHENNAI, '9840011111')->get('/api/v1/approvals')->assertJsonCount(1, 'data')->assertJsonPath('data.0.waiting_on.escalated_to', 'Principal');

    // The accountant can still decide it.
    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
});

it('records nothing when the module cannot finish the approved action', function () {
    [$note, $id] = askRefund($this->priya, $this->chennai, '4650.00', 'explode');

    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/approve")->assertServerError();

    expect(decisions($id))->toBe([])
        ->and(DB::connection('owner')->table('approval_requests')->where('ulid', $id)->value('status'))->toBe('pending');
});

it('lets a school change who approves; requests already waiting keep their steps', function () {
    [, $waiting] = askRefund($this->priya, $this->chennai, '4650.00');
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    // Modules' own workflows (student corrections, decision 98) are listed too.
    $refund = collect($priya->get('/api/v1/approval-workflows')->assertOk()->json('data'))->firstWhere('key', 'test.refund');
    expect($refund['min_amount'])->toBe('500.00')
        ->and($refund['steps'][0]['role']['name'])->toBe('Accountant')
        ->and($refund['steps'][1]['min_amount'])->toBe('10000.00');

    $principal = Role::on('owner')->where('school_id', $this->chennai->id)->where('template_key', 'principal')->value('ulid');
    $priya->put('/api/v1/approval-workflows/test.refund', [
        'is_active' => true, 'min_amount' => '1000', 'steps' => [['role' => $principal], ['person' => $this->membershipOf($this->senthil, $this->chennai)->ulid]],
    ])->assertOk()->assertJsonPath('data.steps.1.person', 'Senthil Kumar')->assertJsonPath('data.min_amount', '1000.00');

    expect(AuditLog::on('owner')->where('event', 'approval_workflow.updated')->count())->toBe(1);

    // The request made before the change still waits for the accountant.
    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$waiting}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

    // A new one follows the new steps.
    [, $new] = askRefund($this->priya, $this->chennai, '2000.00', 'Second refund');
    $this->signIn(self::HOST_CHENNAI, '9840011111')->post("/api/v1/approvals/{$new}/approve")->assertOk()->assertJsonPath('data.waiting_on.person', 'Senthil Kumar');

    $priya->put('/api/v1/approval-workflows/test.refund', ['is_active' => true, 'steps' => [['role' => 'not-a-role-ulid-000000000']]])
        ->assertStatus(422);
});

it('lets the vice principal see workflows but not change them, and keeps them from a class teacher', function () {
    $this->giveRoles($this->divya, $this->chennai, ['vice_principal']);
    $vp = $this->makeUser('Anitha Rajan', '9840033333');
    $this->grant($vp, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vp, $this->chennai, ['vice_principal']);

    $browser = $this->signIn(self::HOST_CHENNAI, '9840033333');
    $browser->get('/api/v1/approval-workflows')->assertOk();
    $browser->put('/api/v1/approval-workflows/test.refund', ['is_active' => false, 'steps' => []])->assertForbidden();

    $this->signIn(self::HOST_CHENNAI, '9840022222')->get('/api/v1/approval-workflows')->assertForbidden();
});

it('shows a request only to the people involved, never to another school', function () {
    [, $id] = askRefund($this->priya, $this->chennai, '4650.00');

    $this->signIn(self::HOST_CHENNAI, '9840022222')->get("/api/v1/approvals/{$id}")->assertNotFound(); // a class teacher
    $this->signIn(self::HOST_CHENNAI, '9840012345')->get("/api/v1/approvals/{$id}")->assertOk();

    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $other = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $other->get("/api/v1/approvals/{$id}")->assertNotFound();
    $other->post("/api/v1/approvals/{$id}/approve")->assertNotFound();
    $other->get('/api/v1/approvals')->assertJsonCount(0, 'data');
});

it('never changes or deletes a decision, and never deletes a request', function () {
    [, $id] = askRefund($this->priya, $this->chennai, '4650.00');
    $this->signIn(self::HOST_CHENNAI, '9840012345')->post("/api/v1/approvals/{$id}/approve")->assertOk();

    asPerson($this->priya, $this->chennai, function () {
        expect(fn () => DB::table('approval_actions')->update(['decision' => 'rejected']))->toThrow(QueryException::class, 'permission denied')
            ->and(fn () => DB::table('approval_actions')->delete())->toThrow(QueryException::class, 'permission denied')
            ->and(fn () => ApprovalRequest::query()->delete())->toThrow(QueryException::class, 'permission denied');
    });
});
