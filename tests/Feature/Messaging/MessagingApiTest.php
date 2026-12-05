<?php

use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\StepDefinition;
use App\Platform\Approvals\WorkflowDefinition;
use App\Platform\Audit\Models\AuditLog;
use App\Platform\Console\Actions\TopUpCredit;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Messaging;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\NoteApprovalHandler;
use Tests\Support\ProbeNote;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));

    $this->karthik = $this->makeUser('Karthik Subramanian', '9840012345', 'karthik@srividya.example');
    $this->grant($this->karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->karthik, $this->chennai, ['accountant']);

    $this->senthil = $this->makeUser('Senthil Kumar', '9840022222');
    $this->grant($this->senthil, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->senthil, $this->chennai, ['class_teacher']);

    Approvals::define(new WorkflowDefinition('test.refund', 'Refund', NoteApprovalHandler::class, [new StepDefinition('accountant')]));
});

function askAsPriya(School $school, User $priya): string
{
    return app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id)->withUser($priya->id), function () {
        $note = ProbeNote::query()->create(['body' => 'Refund for Kavya Murugan']);

        return app(Approvals::class)->request('test.refund', $note, 'Refund ₹4,650 to Kavya Murugan', ['amount' => '4650.00'], '4650.00')->ulid;
    });
}

it('tells the approver a request is waiting, and the requester how it was decided', function () {
    $id = askAsPriya($this->chennai, $this->priya);

    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $karthik->get('/api/v1/notifications')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.unread', 1)
        ->assertJsonPath('data.0.type', 'approvals.waiting')
        ->assertJsonPath('data.0.title', 'Waiting for your approval')
        ->assertJsonPath('data.0.body', 'Priya Raghavan asked: Refund ₹4,650 to Kavya Murugan')
        ->assertJsonPath('data.0.link', '/approvals');

    $karthik->post("/api/v1/approvals/{$id}/reject", ['comment' => 'Fee was paid by cheque; no refund due'])->assertOk();

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/notifications/unread')->assertJsonPath('data.unread', 1);
    $priya->get('/api/v1/notifications')
        ->assertJsonPath('data.0.title', 'Not approved: Refund ₹4,650 to Kavya Murugan')
        ->assertJsonPath('data.0.body', 'Karthik Subramanian: Fee was paid by cheque; no refund due')
        ->assertJsonPath('data.0.link', '/approvals?box=mine');

    // The email went too.
    expect(DB::connection('owner')->table('messages')->where('template_key', 'approvals.rejected')->where('channel', 'email')->value('status'))->toBe('delivered');
});

it('tells the people who manage workflows when nobody can approve a step', function () {
    // Nobody holds Accountant any more; the step goes to the Principal, and Priya (School Admin) hears about it.
    DB::connection('owner')->table('role_assignments')->whereIn('role_id', DB::connection('owner')->table('roles')->where('template_key', 'accountant')->pluck('id'))->delete();

    askAsPriya($this->chennai, $this->priya);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->get('/api/v1/notifications')
        ->assertJsonPath('data.0.type', 'approvals.no_approver')
        ->assertJsonPath('data.0.body', 'Nobody holds Accountant, so "Refund ₹4,650 to Kavya Murugan" went to the Principal. Give the role to someone, or change the approval steps.');
});

it('marks a person\'s own notifications read, one or all, and never someone else\'s', function () {
    askAsPriya($this->chennai, $this->priya);
    askAsPriya($this->chennai, $this->priya);

    $karthik = $this->signIn(self::HOST_CHENNAI, '9840012345');
    $ids = collect($karthik->get('/api/v1/notifications')->json('data'))->pluck('id');
    expect($ids)->toHaveCount(2);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->post("/api/v1/notifications/{$ids[0]}/read")->assertNotFound();

    $karthik->post("/api/v1/notifications/{$ids[0]}/read")->assertOk()->assertJsonPath('data.read_at', fn ($value) => $value !== null);
    $karthik->get('/api/v1/notifications/unread')->assertJsonPath('data.unread', 1);
    $karthik->get('/api/v1/notifications?unread=1')->assertJsonCount(1, 'data');
    $karthik->post('/api/v1/notifications/read-all')->assertOk();
    $karthik->get('/api/v1/notifications/unread')->assertJsonPath('data.unread', 0);
});

it('lets a person choose channels and quiet hours, but not switch off what cannot be', function () {
    $senthil = $this->signIn(self::HOST_CHENNAI, '9840022222');

    $senthil->get('/api/v1/me/notification-preferences')->assertOk()
        ->assertJsonPath('data.quiet_hours', ['from' => '21:00', 'to' => '07:00'])
        ->assertJsonPath('data.locked_categories', ['transactional'])
        ->assertJsonPath('data.choices.0', ['category' => 'service', 'channel' => 'push', 'enabled' => true]);

    $senthil->put('/api/v1/me/notification-preferences', [
        'quiet_hours' => ['from' => '22:00', 'to' => '06:30'],
        'choices' => [['category' => 'transactional', 'channel' => 'sms', 'enabled' => false]],
    ])->assertStatus(422)->assertJsonValidationErrors(['choices.0.category' => __('messaging.preferences_locked')]);

    $senthil->put('/api/v1/me/notification-preferences', [
        'quiet_hours' => ['from' => '22:00', 'to' => '06:30'],
        'choices' => [['category' => 'promotional', 'channel' => 'whatsapp', 'enabled' => false]],
    ])->assertOk()
        ->assertJsonPath('data.quiet_hours', ['from' => '22:00', 'to' => '06:30'])
        ->assertJsonPath('data.choices.7', ['category' => 'promotional', 'channel' => 'whatsapp', 'enabled' => false]);
});

it('shows the message log and credit to those allowed, with numbers in part', function () {
    app(TopUpCredit::class)->handle('sri-vidya-chennai', Channel::Sms, Money::of('500.00', 'INR'), 'Invoice VM/2026/118');
    askAsPriya($this->chennai, $this->priya);

    $this->signIn(self::HOST_CHENNAI, '9840022222')->get('/api/v1/messaging/messages')->assertForbidden();

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/messaging/messages?channel=email')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.recipient', 'Karthik Subramanian')
        ->assertJsonPath('data.0.to', 'ka•••@srividya.example')
        ->assertJsonPath('data.0.status', 'delivered');
    $priya->get('/api/v1/messaging/messages?search=karthik')->assertJsonCount(2, 'data');

    $priya->get('/api/v1/messaging/wallets')->assertOk()
        ->assertJsonPath('data.0', fn ($wallet) => $wallet['channel'] === 'sms' && $wallet['balance'] === '500.00' && $wallet['scope'] === 'school' && $wallet['price'] === '0.25');
    $priya->get('/api/v1/messaging/wallets/transactions')->assertOk()
        ->assertJsonPath('data.0.kind', 'topup')->assertJsonPath('data.0.note', 'Invoice VM/2026/118');
});

it('lets a school change a message\'s wording, with only the placeholders it has', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $waiting = collect($priya->get('/api/v1/messaging/templates')->assertOk()->json('data'))->firstWhere('key', 'approvals.waiting');
    expect($waiting['variables'])->toBe(['requester', 'title'])
        ->and($waiting['name'])->toBe('A request is waiting for approval')
        ->and(collect($waiting['texts'])->firstWhere(fn ($t) => $t['channel'] === 'in_app' && $t['language'] === 'ta')['customised'])->toBeFalse();

    $priya->put('/api/v1/messaging/templates/approvals.waiting/in_app/en', ['subject' => 'Please approve', 'body' => '{{ requester }} needs {{ amount }}'])
        ->assertStatus(422)->assertJsonValidationErrors('body');

    $priya->put('/api/v1/messaging/templates/approvals.waiting/in_app/en', ['subject' => 'Please approve', 'body' => '{{ requester }} is waiting on you: {{ title }}'])
        ->assertOk()->assertJsonPath('data.customised', true)->assertJsonPath('data.version', 1);
    $priya->put('/api/v1/messaging/templates/approvals.waiting/in_app/en', ['subject' => 'Please approve', 'body' => '{{ requester }} is waiting for you: {{ title }}'])
        ->assertJsonPath('data.version', 2);
    $priya->put('/api/v1/messaging/templates/approvals.waiting/sms/en', ['body' => 'x'])->assertStatus(422)->assertJsonValidationErrors('channel');
    $priya->put('/api/v1/messaging/templates/nothing.here/in_app/en', ['body' => 'x'])->assertNotFound();
    $this->signIn(self::HOST_CHENNAI, '9840022222')->put('/api/v1/messaging/templates/approvals.waiting/in_app/en', ['body' => 'x'])->assertForbidden();

    expect(AuditLog::on('owner')->where('subject_type', 'message_template')->count())->toBe(2);

    askAsPriya($this->chennai, $this->priya);
    $this->signIn(self::HOST_CHENNAI, '9840012345')->get('/api/v1/notifications')
        ->assertJsonPath('data.0.title', 'Please approve')
        ->assertJsonPath('data.0.body', 'Priya Raghavan is waiting for you: Refund ₹4,650 to Kavya Murugan');
});

it('sends to people by account through their membership here', function () {
    $sent = app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), fn () => app(Messaging::class)
        ->toUsers([$this->priya->id, $this->lakshmi->id, $this->arun->id])
        ->template('approvals.expired', ['title' => 'Refund'])->send());

    // Lakshmi through the trust's membership; Arun works at another trust's school and is left out.
    expect($sent->total)->toBe(2)
        ->and(DB::connection('owner')->table('notifications')->pluck('user_id')->sort()->values()->all())->toBe(collect([$this->priya->id, $this->lakshmi->id])->sort()->values()->all());
});
