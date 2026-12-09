<?php

use App\Modules\Books\Models\AccountMapping;
use App\Modules\Fees\Models\GatewayAccount;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/*
| Online payments, part A (decision 124, Phase 4a M5; document 12, Section 3): the Accountant
| connects a legal entity's own Razorpay account. The keys are tried with Razorpay first, kept
| encrypted, never shown again, and asked for with the password again. Connecting again ends the
| account before. The account gets its clearing account in the entity's books.
*/

require_once __DIR__.'/FeesHelpers.php';

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
    [$this->trust, $this->bank] = asChennaiAccountant($this, function () {
        $trust = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();

        return [$trust->ulid, BankAccount::query()->where('legal_entity_id', $trust->id)->orderBy('id')->firstOrFail()->ulid];
    });
    Http::preventStrayRequests();
});

function connectGateway(TestCase $t, array $more = []): TestResponse
{
    return $t->browser->post('/api/v1/fees/gateway-accounts', [
        'entity' => $t->trust, 'provider' => 'razorpay', 'key_id' => 'rzp_test_A1b2C3d4E5f6G7', 'key_secret' => 's3cr3tK3yFromRazorpay',
        'webhook_secret' => 'whsec-0123456789', 'settlement_bank_account' => $t->bank, 'password' => TestCase::PASSWORD, ...$more,
    ]);
}

it('connects a Razorpay account once its keys work, and keeps the secrets hidden', function () {
    Http::fake(['api.razorpay.com/v1/payments*' => Http::response(['entity' => 'collection', 'count' => 0, 'items' => []])]);

    connectGateway($this, ['password' => 'wrong'])->assertStatus(422)->assertJsonValidationErrors('password');
    Http::assertNothingSent();

    $account = connectGateway($this)->assertCreated()->json('data');
    expect($account)->toMatchArray(['provider' => 'razorpay', 'test_mode' => true, 'connected_by' => 'Priya Raghavan'])
        ->and($account['key_id'])->toEndWith('f6G7')->not->toContain('rzp_test')
        ->and($account['settlement_account'])->toStartWith('State Bank of India');
    // The keys were tried with Razorpay, with basic authentication.
    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.razorpay.com/v1/payments')
        && $r->header('Authorization')[0] === 'Basic '.base64_encode('rzp_test_A1b2C3d4E5f6G7:s3cr3tK3yFromRazorpay'));

    // Never sent back, and encrypted where they are kept; the audit log says they changed, not what they are.
    $list = $this->browser->get('/api/v1/fees/gateway-accounts')->assertOk();
    expect($list->getContent())->not->toContain('s3cr3tK3y')->not->toContain('whsec-')->not->toContain('rzp_test_A1b2');
    $raw = DB::connection('owner')->table('gateway_accounts')->sole();
    expect($raw->key_secret)->not->toContain('s3cr3tK3y')->and(Crypt::decryptString($raw->key_secret))->toBe('s3cr3tK3yFromRazorpay')
        ->and($raw->webhook_secret)->not->toContain('whsec-');
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'gateway_account.created')->sole();
    expect($log->new_values)->not->toContain('s3cr3tK3y')->not->toContain('whsec-')->toContain('[hidden]');

    // Its clearing account opens in the trust's books, under Payment Gateway Clearing.
    asChennaiAccountant($this, function () use ($raw) {
        $mapping = AccountMapping::query()->with('account.parent')->where('system_key', "gateway_clearing:{$raw->id}")->sole();
        expect($mapping->account->name)->toBe('Razorpay Clearing (key ending f6G7)')
            ->and($mapping->account->parent->name)->toBe('Payment Gateway Clearing');
    });
});

it('refuses keys Razorpay does not accept, or cannot check', function () {
    Http::fakeSequence('api.razorpay.com/*')->push(['error' => ['code' => 'BAD_REQUEST_ERROR']], 401)->push('down', 503);

    connectGateway($this)->assertStatus(422)->assertJsonValidationErrors(['key_secret' => 'The gateway did not accept this key ID and secret. Copy them again from its dashboard.']);
    connectGateway($this)->assertStatus(422)->assertJsonValidationErrors(['key_secret' => 'The gateway could not be reached to check the keys. Try again in a few minutes.']);
    connectGateway($this, ['key_id' => 'rzp test key'])->assertStatus(422)->assertJsonValidationErrors('key_id');
    connectGateway($this, ['webhook_secret' => 'short'])->assertStatus(422)->assertJsonValidationErrors('webhook_secret');
    expect(DB::connection('owner')->table('gateway_accounts')->count())->toBe(0);
});

it('ends the account before when another is connected, and stops one on request', function () {
    Http::fake(['api.razorpay.com/*' => Http::response(['items' => []])]);
    $first = connectGateway($this)->assertCreated()->json('data');
    $second = connectGateway($this, ['key_id' => 'rzp_live_Z9y8X7w6V5u4T3'])->assertCreated()->json('data');
    expect($second['test_mode'])->toBeFalse();

    $entity = collect($this->browser->get('/api/v1/fees/gateway-accounts')->json('data'))->firstWhere('id', $this->trust);
    expect($entity['account']['id'])->toBe($second['id']);
    $this->browser->post("/api/v1/fees/gateway-accounts/{$first['id']}/end")->assertStatus(422)->assertJsonValidationErrors('account');
    $this->browser->post("/api/v1/fees/gateway-accounts/{$second['id']}/end")->assertOk();
    expect(collect($this->browser->get('/api/v1/fees/gateway-accounts')->json('data'))->firstWhere('id', $this->trust)['account'])->toBeNull();

    // In the database: one active account an entity, settling into a bank account of its own, never deleted.
    asChennaiAccountant($this, function () {
        $account = GatewayAccount::query()->orderBy('id')->firstOrFail();
        expect(fn () => DB::transaction(fn () => GatewayAccount::query()->whereKey($account->id)->update(['is_active' => true, 'ended_at' => null])))->not->toThrow(QueryException::class);
        expect(fn () => DB::transaction(fn () => GatewayAccount::query()->whereKeyNot($account->id)->update(['is_active' => true, 'ended_at' => null])))
            ->toThrow(QueryException::class, 'gateway_accounts_one_active');
        $other = LegalEntity::query()->where('name', '<>', 'Sri Vidya Educational Trust')->first();
        if ($other !== null) {
            expect(fn () => DB::transaction(fn () => GatewayAccount::query()->whereKey($account->id)->update(['legal_entity_id' => $other->id])))->toThrow(QueryException::class, 'gateway_bank');
        }
        expect(fn () => DB::transaction(fn () => GatewayAccount::query()->delete()))->toThrow(QueryException::class, 'permission denied');
    });
});

it('lets only the Accountant connect, and keeps the test gateway out of production', function () {
    $selvi = $this->makeUser('Selvi Rajan', email: 'selvi@srividya.example');
    $this->grant($selvi, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($selvi, $this->chennai, ['cashier']);
    $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example')->get('/api/v1/fees/gateway-accounts')->assertForbidden();

    expect($this->browser->get('/api/v1/fees/gateway-accounts')->json('meta.providers'))->toBe(['razorpay', 'fake']);
    connectGateway($this, ['provider' => 'fake', 'key_id' => 'fake_trust'])->assertCreated()->assertJsonPath('data.test_mode', true);
    Http::assertNothingSent();

    config(['services.gateway.fake_allowed' => false]);
    expect($this->browser->get('/api/v1/fees/gateway-accounts')->json('meta.providers'))->toBe(['razorpay']);
    connectGateway($this, ['provider' => 'fake', 'key_id' => 'fake_trust'])->assertStatus(422)->assertJsonValidationErrors('provider');
});
