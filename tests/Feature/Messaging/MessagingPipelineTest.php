<?php

use App\Platform\Console\Actions\TopUpCredit;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Notifications\ChannelIdentityNotifier;
use App\Platform\Messaging\Actions\SaveMessageTemplate;
use App\Platform\Messaging\Actions\SavePreferences;
use App\Platform\Messaging\ChannelDrivers;
use App\Platform\Messaging\DeliveryReceipts;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Enums\Priority;
use App\Platform\Messaging\Events\AddressReportedInvalid;
use App\Platform\Messaging\Jobs\DeliverMessage;
use App\Platform\Messaging\MessageTemplates;
use App\Platform\Messaging\Messaging;
use App\Platform\Messaging\Models\CreditWallet;
use App\Platform\Messaging\Models\Message;
use App\Platform\Messaging\Pipeline;
use App\Platform\Messaging\TemplateDefinition;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ProbeNote;
use Tests\Support\RecordingDriver;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);

    // 10:00 in India: outside the default quiet hours.
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));

    MessageTemplates::define(new TemplateDefinition('test.fee_due', MessageCategory::Transactional, ['name', 'amount'],
        [Channel::InApp, Channel::WhatsApp, Channel::Sms, Channel::Email]));
    MessageTemplates::define(new TemplateDefinition('test.circular', MessageCategory::Service, ['title'], [Channel::InApp, Channel::Email]));

    $this->inSchool($this->chennai, function () {
        $save = app(SaveMessageTemplate::class);
        $fee = MessageTemplates::definition('test.fee_due');
        $save->handle($fee, Channel::InApp, 'en', ['subject' => 'Fee due', 'body' => 'Dear {{ name }}, ₹{{ amount }} is due.']);
        $save->handle($fee, Channel::Email, 'en', ['subject' => 'Fee due', 'body' => 'Dear {{ name }}, ₹{{ amount }} is due.']);
        $save->handle($fee, Channel::WhatsApp, 'en', ['body' => 'Dear {{ name }}, ₹{{ amount }} is due.', 'whatsapp_template_name' => 'fee_due', 'provider_status' => 'approved']);
        $save->handle($fee, Channel::Sms, 'en', ['body' => 'Dear {{ name }}, Rs {{ amount }} is due. -SVMS', 'dlt_template_id' => '1107160000000012345', 'provider_status' => 'approved']);
        $circular = MessageTemplates::definition('test.circular');
        $save->handle($circular, Channel::InApp, 'en', ['subject' => 'Circular', 'body' => '{{ title }}']);
        $save->handle($circular, Channel::Email, 'en', ['subject' => 'Circular', 'body' => '{{ title }}']);
    });
});

/** Sends $template to these people in Chennai, about a note so the duplicate check has a record. */
function sendTo(School $school, array $users, string $template = 'test.fee_due', array $variables = ['name' => 'Kavya', 'amount' => '4650.00'], Priority $priority = Priority::Normal, ?ProbeNote $about = null): void
{
    app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id), function () use ($users, $template, $variables, $priority, $about) {
        $about ??= ProbeNote::query()->create(['body' => 'Term 2 fee']);
        app(Messaging::class)->toUsers(array_map(fn (User $user) => $user->id, $users))->about($about)
            ->template($template, $variables)->priority($priority)->send();
    });
}

/** @return list<array{channel: string, status: string, reason: ?string, cost: string}> */
function attempts(): array
{
    return DB::connection('owner')->table('messages')->orderBy('id')->get()
        ->map(fn ($row) => ['channel' => $row->channel, 'status' => $row->status, 'reason' => $row->skip_reason ?? $row->error_code, 'cost' => $row->cost])
        ->all();
}

function balance(string $channel): ?string
{
    $value = DB::connection('owner')->table('credit_wallets')->where('channel', $channel)->value('balance');

    return $value === null ? null : (string) $value;
}

function topUp(string $channel, string $amount): void
{
    app(TopUpCredit::class)->handle('sri-vidya-chennai', Channel::from($channel), Money::of($amount, 'INR'), 'Invoice VM/2026/118');
}

it('sends in-app at once and the first paid channel that works, and charges for it', function () {
    topUp('whatsapp', '10.00');

    sendTo($this->chennai, [$this->priya]);

    expect(attempts())->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'whatsapp', 'status' => 'delivered', 'reason' => null, 'cost' => '0.80'],
    ])->and(balance('whatsapp'))->toBe('9.20');

    $notification = DB::connection('owner')->table('notifications')->sole();
    expect($notification->user_id)->toBe($this->priya->id)
        ->and($notification->title)->toBe('Fee due')
        ->and($notification->body)->toBe('Dear Kavya, ₹4650.00 is due.');

    expect(DB::connection('owner')->table('credit_transactions')->orderBy('id')->pluck('kind')->all())->toBe(['topup', 'usage'])
        ->and((string) DB::connection('owner')->table('message_batches')->value('cost'))->toBe('0.80');
});

it('falls back when a number is wrong, gives the credit back, and reports the number', function () {
    Event::fake([AddressReportedInvalid::class]);
    topUp('whatsapp', '10.00');
    topUp('sms', '10.00');
    $karthik = $this->makeUser('Karthik Subramanian', '9840000000', 'karthik@srividya.example');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);

    sendTo($this->chennai, [$karthik]);

    expect(attempts())->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'invalid_number', 'cost' => '0.00'],
        ['channel' => 'sms', 'status' => 'failed', 'reason' => 'invalid_number', 'cost' => '0.00'],
        ['channel' => 'email', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
    ])->and(balance('whatsapp'))->toBe('10.00')->and(balance('sms'))->toBe('10.00');

    Event::assertDispatchedTimes(AddressReportedInvalid::class, 2);
    expect(DB::connection('owner')->table('messages')->where('channel', 'email')->value('fallback_of_id'))->not->toBeNull();
});

it('skips paid channels without credit, and tells the wallet holders once a day', function () {
    sendTo($this->chennai, [$this->priya]);

    expect(array_slice(attempts(), 0, 4))->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'whatsapp', 'status' => 'skipped', 'reason' => 'no_credit', 'cost' => '0.00'],
        // Priya holds messaging.wallet.view, so the notice reaches her too, in-app and by email.
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'email', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
    ]);
    expect(DB::connection('owner')->table('notifications')->where('type', 'messaging.no_credit')->value('title'))->toBe('WhatsApp credit has run out');

    sendTo($this->chennai, [$this->priya], variables: ['name' => 'Arjun', 'amount' => '1200.00']);

    expect(DB::connection('owner')->table('message_batches')->where('template_key', 'messaging.no_credit')->count())->toBe(2)
        ->and(DB::connection('owner')->table('messages')->where('template_key', 'test.fee_due')->where('channel', 'email')->count())->toBe(2);
});

it('sends nothing on a paid channel until the school\'s template is approved', function () {
    topUp('whatsapp', '10.00');
    topUp('sms', '10.00');
    $this->inSchool($this->chennai, fn () => app(SaveMessageTemplate::class)->handle(MessageTemplates::definition('test.fee_due'), Channel::WhatsApp, 'en',
        ['body' => 'Dear {{ name }}, ₹{{ amount }} is due now.', 'whatsapp_template_name' => 'fee_due_v2', 'provider_status' => 'submitted']));

    sendTo($this->chennai, [$this->priya]);

    expect(array_column(attempts(), 'reason', 'channel'))->toBe(['in_app' => null, 'whatsapp' => 'template_not_approved', 'sms' => null])
        ->and(balance('whatsapp'))->toBe('10.00')->and(balance('sms'))->toBe('9.75');
});

it('respects a person\'s opt-out, except for in-app and transactional messages', function () {
    $this->inSchool($this->chennai, fn () => app(SavePreferences::class)->handle($this->priya->id, ['from' => '22:00', 'to' => '06:00'],
        [['category' => 'service', 'channel' => 'email', 'enabled' => false]]));

    sendTo($this->chennai, [$this->priya], 'test.circular', ['title' => 'School closed on Monday for Pongal']);

    expect(attempts())->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'email', 'status' => 'skipped', 'reason' => 'opted_out', 'cost' => '0.00'],
    ]);
});

it('holds everything but in-app during quiet hours, and sends the rest when they end', function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-07 22:30', 'Asia/Kolkata'));

    sendTo($this->chennai, [$this->priya], 'test.circular', ['title' => 'Annual day on Saturday']);

    $job = null;
    Queue::assertPushedOn('messaging', DeliverMessage::class, function (DeliverMessage $pushed) use (&$job) {
        $job = $pushed;

        return true;
    });

    $this->inSchool($this->chennai, fn () => $job->handle(app(Pipeline::class)));

    expect(attempts())->toBe([['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00']]);
    Queue::assertPushed(DeliverMessage::class, fn (DeliverMessage $held) => $held->afterQuietHours
        && CarbonImmutable::instance($held->delay)->equalTo(CarbonImmutable::parse('2026-12-08 07:00', 'Asia/Kolkata')));

    $this->inSchool($this->chennai, fn () => (new DeliverMessage($job->batchId, $job->recipientType, $job->recipientId, true))->handle(app(Pipeline::class)));
    expect(array_column(attempts(), 'channel'))->toBe(['in_app', 'email']);
});

it('sends an emergency on every channel at once, even at night and without opt-outs', function () {
    topUp('whatsapp', '10.00');
    topUp('sms', '10.00');
    topUp('voice', '10.00');
    $this->travelTo(CarbonImmutable::parse('2026-12-07 23:15', 'Asia/Kolkata'));

    sendTo($this->chennai, [$this->priya], priority: Priority::Emergency);

    // Voice is not a channel of this message, so it is not tried.
    expect(array_column(attempts(), 'status', 'channel'))->toBe(['in_app' => 'delivered', 'whatsapp' => 'delivered', 'sms' => 'delivered', 'email' => 'delivered'])
        ->and(balance('voice'))->toBe('10.00');
});

it('does not send the same message about the same record twice within ten minutes', function () {
    $note = $this->inSchool($this->chennai, fn () => ProbeNote::query()->create(['body' => 'Term 2 fee']));

    sendTo($this->chennai, [$this->priya], 'test.circular', ['title' => 'PTA meeting'], about: $note);
    sendTo($this->chennai, [$this->priya], 'test.circular', ['title' => 'PTA meeting'], about: $note);

    expect(attempts())->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'email', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'in_app', 'status' => 'skipped', 'reason' => 'duplicate', 'cost' => '0.00'],
    ]);
});

it('moves to the next channel when no delivery receipt comes', function () {
    topUp('whatsapp', '10.00');
    topUp('sms', '10.00');
    $selvi = $this->makeUser('Selvi Arumugam', '9840001111', 'selvi@srividya.example');
    $this->grant($selvi, MemberType::Staff, school: $this->chennai);

    sendTo($this->chennai, [$selvi]);
    expect(array_column(attempts(), 'status', 'channel'))->toBe(['in_app' => 'delivered', 'whatsapp' => 'sent']);

    $this->travel(16)->minutes();
    $moved = $this->inSchool($this->chennai, fn () => app(DeliveryReceipts::class)->expireOverdue(CarbonImmutable::now('UTC')));

    expect($moved)->toBe(1)
        ->and(attempts())->toBe([
            ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
            ['channel' => 'whatsapp', 'status' => 'failed', 'reason' => 'no_receipt', 'cost' => '0.80'],
            ['channel' => 'sms', 'status' => 'sent', 'reason' => null, 'cost' => '0.25'],
        ]);
});

it('keeps one school\'s messages and credit from another', function () {
    topUp('whatsapp', '10.00');
    sendTo($this->chennai, [$this->priya]);

    $this->inSchool($this->madurai, function () {
        expect(Message::query()->count())->toBe(0)
            ->and(CreditWallet::query()->count())->toBe(0);
    });
});

it('sends sign-in text messages through the SMS driver, without a school', function () {
    $driver = new RecordingDriver(Channel::Sms);
    app(ChannelDrivers::class)->use($driver);
    Mail::fake();

    app(ChannelIdentityNotifier::class)->sendOtp('9876543210', '482913', 5);

    expect($driver->sent)->toHaveCount(1)
        ->and($driver->sent[0]->to)->toBe('9876543210')
        ->and($driver->sent[0]->body)->toContain('482913')
        ->and(DB::connection('owner')->table('messages')->count())->toBe(0);
});

it('skips WhatsApp when the school\'s plan does not include it, and goes on to the next channel', function () {
    $this->subscribe($this->trustA, $this->makePlan('basic', ['whatsapp' => ['enabled' => false]]));
    topUp('whatsapp', '10.00');
    topUp('sms', '10.00');

    sendTo($this->chennai, [$this->priya]);

    expect(attempts())->toBe([
        ['channel' => 'in_app', 'status' => 'delivered', 'reason' => null, 'cost' => '0.00'],
        ['channel' => 'whatsapp', 'status' => 'skipped', 'reason' => 'not_in_plan', 'cost' => '0.00'],
        ['channel' => 'sms', 'status' => 'delivered', 'reason' => null, 'cost' => '0.25'],
    ])->and(balance('whatsapp'))->toBe('10.00');
});
