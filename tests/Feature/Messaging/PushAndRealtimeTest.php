<?php

use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Messaging\Events\NotificationCreated;
use App\Platform\Messaging\Jobs\DeliverMessage;
use App\Platform\Messaging\Messaging;
use App\Platform\Messaging\MessagingServiceProvider;
use App\Platform\Messaging\Pipeline;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00', 'Asia/Kolkata'));
});

/** A service account key file like the one Firebase gives, with a fresh RSA key. Returns the public key. */
function fakeFirebaseProject(): string
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $path = sys_get_temp_dir().'/vidyamesh-fcm-'.getmypid().'.json';
    file_put_contents($path, json_encode([
        'type' => 'service_account',
        'project_id' => 'vidyamesh-test',
        'client_email' => 'push@vidyamesh-test.iam.gserviceaccount.com',
        'private_key' => $private,
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ]));
    config(['services.fcm.credentials' => $path, 'messaging.drivers.push' => 'fcm']);
    Cache::forget('fcm:access-token');

    return openssl_pkey_get_details($key)['key'];
}

function sendExpiredNotice(School $school, User $person): void
{
    app(Tenancy::class)->run(TenantContext::school($school->organization_id, $school->id), fn () => app(Messaging::class)
        ->toUsers([$person->id])->template('approvals.expired', ['title' => 'Refund ₹4,650 to Kavya Murugan'])->send());
}

function pushRows(): array
{
    return DB::connection('owner')->table('messages')->where('channel', 'push')->get(['status', 'provider', 'error_code'])->map(fn ($r) => (array) $r)->all();
}

it('pushes to each of a person\'s devices through FCM, and forgets a token FCM no longer knows', function () {
    $publicKey = fakeFirebaseProject();

    $phone = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $phone->put('/api/v1/auth/devices/current/push-token', ['token' => 'fcm-token-phone-'.str_repeat('a', 20)])->assertOk()->assertJsonPath('data.push', true);
    $tablet = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $tablet->put('/api/v1/auth/devices/current/push-token', ['token' => 'fcm-token-tablet-'.str_repeat('b', 20)])->assertOk();

    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token', 'expires_in' => 3600]),
        'fcm.googleapis.com/*' => function (Request $request) {
            return str_contains($request->body(), 'tablet')
                ? Http::response(['error' => ['code' => 404, 'status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                : Http::response(['name' => 'projects/vidyamesh-test/messages/0:1700000000000000%31bd1c9631bd1c96']);
        },
    ]);

    sendExpiredNotice($this->chennai, $this->priya);

    expect(pushRows())->toBe([['status' => 'sent', 'provider' => 'fcm', 'error_code' => null]]);

    // The token request is a JWT signed with the service account's key.
    Http::assertSent(function (Request $request) use ($publicKey) {
        if ($request->url() !== 'https://oauth2.googleapis.com/token') {
            return false;
        }
        [$header, $claims, $signature] = explode('.', $request['assertion']);
        $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));

        return openssl_verify("{$header}.{$claims}", $decode($signature), $publicKey, OPENSSL_ALGO_SHA256) === 1
            && json_decode($decode($claims), true)['scope'] === 'https://www.googleapis.com/auth/firebase.messaging';
    });
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://fcm.googleapis.com/v1/projects/vidyamesh-test/messages:send')
        && $request->hasHeader('Authorization', 'Bearer ya29.test-token')
        && $request['message']['notification']['title'] === 'Closed: Refund ₹4,650 to Kavya Murugan'
        && $request['message']['data']['type'] === 'approvals.expired');

    expect(DB::connection('owner')->table('user_devices')->whereNotNull('push_token')->pluck('push_token_hash')->all())->toBe([hash('sha256', 'fcm-token-phone-'.str_repeat('a', 20))]);

    // Signing a device out takes its token with it.
    $phone->post('/api/v1/auth/logout');
    expect(DB::connection('owner')->table('user_devices')->whereNotNull('push_token')->count())->toBe(0);
});

it('sends no push to someone without a device, and holds push during quiet hours', function () {
    Http::fake();
    fakeFirebaseProject();

    sendExpiredNotice($this->chennai, $this->priya);
    expect(pushRows())->toBe([]);
    Http::assertNothingSent();

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')
        ->put('/api/v1/auth/devices/current/push-token', ['token' => 'fcm-token-phone-'.str_repeat('a', 20)]);
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test-token']),
        'fcm.googleapis.com/*' => Http::response(['name' => 'projects/vidyamesh-test/messages/1']),
    ]);
    DB::connection('owner')->table('messages')->delete();
    Cache::flush();

    $this->travelTo(CarbonImmutable::parse('2026-12-07 22:30', 'Asia/Kolkata'));
    Queue::fake();
    sendExpiredNotice($this->chennai, $this->priya);
    $job = null;
    Queue::assertPushed(DeliverMessage::class, function ($pushed) use (&$job) {
        $job = $pushed;

        return true;
    });
    app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), fn () => $job->handle(app(Pipeline::class)));

    expect(DB::connection('owner')->table('messages')->pluck('channel')->all())->toBe(['in_app']);
});

it('moves a token to the device that sent it last, so a shared phone stops getting the first person\'s messages', function () {
    $divya = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($divya, MemberType::Staff, school: $this->chennai);
    $token = 'fcm-token-shared-'.str_repeat('c', 20);

    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->put('/api/v1/auth/devices/current/push-token', ['token' => $token])->assertOk();
    $this->signIn(self::HOST_CHENNAI, '9840011111')->put('/api/v1/auth/devices/current/push-token', ['token' => $token])->assertOk();

    $holders = DB::connection('owner')->table('user_devices')->where('push_token_hash', hash('sha256', $token))->pluck('user_id')->all();
    expect($holders)->toBe([$divya->id])
        ->and(DB::connection('owner')->table('user_devices')->where('user_id', $this->priya->id)->whereNotNull('push_token')->count())->toBe(0);
});

it('refuses a push token for a device the person is not signed in on', function () {
    $this->getJson('/api/v1/auth/devices/current/push-token')->assertStatus(405);
    $this->browser(self::HOST_CHENNAI)->put('/api/v1/auth/devices/current/push-token', ['token' => str_repeat('x', 30)])->assertUnauthorized();
    $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example')->put('/api/v1/auth/devices/current/push-token', ['token' => 'short'])->assertStatus(422);
});

it('announces a new bell message on the person\'s own channel in that school', function () {
    Event::fake([NotificationCreated::class]);

    sendExpiredNotice($this->chennai, $this->priya);

    $school = DB::connection('owner')->table('schools')->where('id', $this->chennai->id)->value('ulid');
    Event::assertDispatched(NotificationCreated::class, fn (NotificationCreated $event) => $event->channel === "school.{$school}.user.{$this->priya->ulid}"
        && $event->broadcastOn()->name === "private-school.{$school}.user.{$this->priya->ulid}"
        && $event->broadcastWith()['id'] === DB::connection('owner')->table('notifications')->value('ulid'));
});

it('lets a person listen only to their own channel in the school they are signed in at', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'reverb.client' => ['host' => 'sri-vidya-chennai.vidyamesh.localhost', 'port' => 8080, 'scheme' => 'http'],
    ]);
    // The broadcaster was chosen when the app started; start again on Reverb, as a server configured for it would.
    app(BroadcastManager::class)->forgetDrivers();
    MessagingServiceProvider::registerChannels();
    $school = fn ($s) => DB::connection('owner')->table('schools')->where('id', $s->id)->value('ulid');
    $mine = "school.{$school($this->chennai)}.user.{$this->priya->ulid}";

    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->get('/api/v1/realtime')->assertOk()
        ->assertJsonPath('data.channel', $mine)
        ->assertJsonPath('data.key', 'test-key')
        ->assertJsonPath('data.port', 8080);

    $priya->post('/api/v1/broadcasting/auth', ['channel_name' => "private-{$mine}", 'socket_id' => '1234.5678'])
        ->assertOk()->assertJsonPath('auth', fn ($auth) => str_starts_with($auth, 'test-key:'));
    $priya->post('/api/v1/broadcasting/auth', ['channel_name' => "private-school.{$school($this->chennai)}.user.{$this->ramesh->ulid}", 'socket_id' => '1234.5678'])
        ->assertForbidden();
    $priya->post('/api/v1/broadcasting/auth', ['channel_name' => "private-school.{$school($this->madurai)}.user.{$this->priya->ulid}", 'socket_id' => '1234.5678'])
        ->assertForbidden();
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/broadcasting/auth', ['channel_name' => "private-{$mine}", 'socket_id' => '1234.5678'])
        ->assertUnauthorized();

    config(['broadcasting.default' => 'null']);
    $priya->get('/api/v1/realtime')->assertOk()->assertJsonPath('data', null);
});
