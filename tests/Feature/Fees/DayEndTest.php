<?php

use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Sequences\Sequences;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Day-end closing (decision 123, Phase 4a M4 part D; document 10, Section 10): a person closes their
| counter with the cash counted by denomination, against what the session should hold; a
| difference needs a reason and is reported. The Accountant records the cash taken to the bank,
| never more than is in hand, which posts Bank against Cash in Hand. The nightly controls check
| Cash in Hand and that no receipt number is missing.
*/

require_once __DIR__.'/FeesHelpers.php';

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->selvi = $this->makeUser('Selvi Rajan', email: 'selvi@srividya.example');
    $this->grant($this->selvi, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($this->selvi, $this->chennai, ['cashier']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
    $this->sections = asChennaiAccountant($this, fn () => Section::query()->pluck('ulid', 'name')->all());
    $this->trust = asChennaiAccountant($this, fn () => LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail()->ulid);
    $this->cashier = $this->signIn(self::HOST_CHENNAI, 'selvi@srividya.example');
    $this->cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '500'])->assertCreated();
    $this->kavya = admitTo($this->browser, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
});

afterEach(function () {
    if (isset($this->setup)) {
        expect(controlFindings($this))->toBe([]);
    }
});

/** A payment at Selvi's counter; answers the receipt. */
function dayPay(TestCase $t, string $amount, string $mode = 'cash', array $more = []): array
{
    return $t->cashier->post('/api/v1/fees/counter/payments', [
        'students' => [studentOf($t, $t->kavya)], 'entity' => $t->trust, 'amount' => $amount, 'mode' => $mode, 'key' => 'key-'.str()->random(12), ...$more,
    ])->assertCreated()->json('data');
}

/** A photo of the bank's slip, uploaded as the browser does; answers its public ID. */
function uploadSlip(Browser $browser): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $image = imagecreatetruecolor(120, 160);
    imagefilledrectangle($image, 0, 0, 120, 160, imagecolorallocate($image, 200, 200, 200));
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    $start = $browser->post('/api/v1/files', ['category' => FeesServiceProvider::DEPOSIT_SLIP_FILES, 'name' => 'slip.png', 'size' => strlen($bytes), 'type' => 'image/png'])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, 'image/png')->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

function closeCounter(TestCase $t, array $pieces, ?string $reason = null): TestResponse
{
    return $t->cashier->post('/api/v1/fees/counter/close', ['denominations' => $pieces, 'reason' => $reason]);
}

/** Day-end closing as Priya sees it. */
function closing(TestCase $t, string $status = 'closed'): array
{
    return $t->browser->get("/api/v1/fees/closing?status={$status}&from=2026-12-01&to=2026-12-31")->assertOk()->json();
}

/** The trust's entries for cash deposits: date, then each line as "code debit credit". */
function depositJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->where('source_type', (new CashDeposit)->getMorphClass())->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

it('closes the counter with the cash counted, against what it should hold', function () {
    dayPay($this, '12000');
    $bank = asChennaiAccountant($this, fn () => BankAccount::query()->orderBy('id')->firstOrFail()->ulid);
    dayPay($this, '3000', 'upi_qr', ['bank_account' => $bank, 'reference' => 'UPI-1']);

    // The counter shows what the drawer should hold: the opening cash and the cash taken.
    expect($this->cashier->get('/api/v1/fees/counter')->assertOk()->json('data.session'))
        ->toMatchArray(['opening_cash' => '500.00', 'collected' => '15000.00', 'receipts' => 2, 'expected_cash' => '12500.00', 'by_mode' => ['cash' => '12000.00', 'upi_qr' => '3000.00']]);

    // 24 notes of ₹500 and 5 of ₹100 make ₹12,500: no reason is needed.
    $closed = closeCounter($this, ['n500' => 24, 'n100' => 5])->assertOk()->json('data');
    expect($closed)->toMatchArray(['status' => 'closed', 'expected_cash' => '12500.00', 'counted_cash' => '12500.00', 'difference' => '0.00', 'difference_reason' => null, 'denominations' => ['n500' => 24, 'n100' => 5]])
        ->and($closed['totals'])->toBe(['cash' => ['count' => 1, 'amount' => '12000.00'], 'upi_qr' => ['count' => 1, 'amount' => '3000.00']]);

    // The counter is closed: no payment goes into it, and a new session can be opened.
    expect($this->cashier->get('/api/v1/fees/counter')->json('data.session'))->toBeNull();
    $this->cashier->post('/api/v1/fees/counter/payments', [
        'students' => [studentOf($this, $this->kavya)], 'entity' => $this->trust, 'amount' => '100', 'mode' => 'cash', 'key' => 'key-after-closing',
    ])->assertStatus(422)->assertJsonValidationErrors('session');
    closeCounter($this, ['n500' => 1])->assertStatus(422)->assertJsonValidationErrors('session');
    $this->cashier->post('/api/v1/fees/counter/session', ['opening_cash' => '0'])->assertCreated();

    // The Accountant sees the closed session, and the cash the trust has in hand.
    $list = closing($this);
    expect($list['data'])->toHaveCount(1)
        ->and($list['data'][0])->toMatchArray(['cashier' => 'Selvi Rajan', 'counted_cash' => '12500.00'])
        ->and($list['meta']['in_hand'][0])->toMatchArray(['entity' => ['id' => $this->trust, 'name' => 'Sri Vidya Educational Trust'], 'amount' => '12000.00'])
        ->and(closing($this, 'open')['data'][0])->toMatchArray(['status' => 'open', 'expected_cash' => '0.00', 'counted_cash' => null]);
});

it('asks why the cash counted differs, and tells the Accountant', function () {
    dayPay($this, '12000');
    closeCounter($this, ['n500' => 24], '  ')->assertStatus(422)
        ->assertJsonValidationErrors(['reason' => 'The cash counted (₹12,000.00) differs from what the counter should hold (₹12,500.00). Say why.']);
    closeCounter($this, ['n500' => -1])->assertStatus(422)->assertJsonValidationErrors(['denominations.n500' => 'Enter how many of each note and coin, such as 0 or 12.']);
    closeCounter($this, ['n2000' => 1])->assertStatus(422)->assertJsonValidationErrors('denominations');

    $closed = closeCounter($this, ['n500' => 24], 'Gave ₹500 change from the drawer to the canteen')->assertOk()->json('data');
    expect($closed)->toMatchArray(['counted_cash' => '12000.00', 'difference' => '-500.00', 'difference_reason' => 'Gave ₹500 change from the drawer to the canteen']);

    $message = DB::connection('owner')->table('messages')->where('template_key', 'fees.cash_difference')->where('channel', 'in_app')->first();
    expect($message->subject)->toBe('Counter cash differs')
        ->and($message->body)->toBe('Selvi Rajan closed the counter on 07/12/2026: ₹12,000.00 counted against ₹12,500.00 expected (-₹500.00). Reason given: Gave ₹500 change from the drawer to the canteen');
});

it('records cash taken to the bank, never more than is in hand, with Bank against Cash in Hand', function () {
    dayPay($this, '12000');
    // Cash in a session still open is in the drawer, not in hand to deposit.
    expect(closing($this)['meta']['in_hand'])->toBe([]);
    closeCounter($this, ['n500' => 25])->assertOk();
    $hand = closing($this)['meta']['in_hand'][0];
    expect($hand['amount'])->toBe('12000.00')->and($hand['bank_accounts'][0]['label'])->toStartWith('State Bank of India');
    $bank = $hand['bank_accounts'][0]['id'];

    $deposit = fn (array $more) => $this->browser->post('/api/v1/fees/cash-deposits', ['bank_account' => $bank, 'date' => '2026-12-07', 'amount' => '12000', 'slip_no' => 'SBI-77812', ...$more]);
    $deposit(['amount' => '12000.01'])->assertStatus(422)->assertJsonValidationErrors(['amount' => 'That is more than the cash in hand, ₹12,000.00.']);
    $deposit(['date' => '2026-12-08'])->assertStatus(422)->assertJsonValidationErrors(['date' => 'Choose today or an earlier day.']);
    $deposit(['amount' => '0'])->assertStatus(422)->assertJsonValidationErrors('amount');
    $deposit(['slip_no' => ''])->assertStatus(422)->assertJsonValidationErrors('slip_no');
    // The cashier sees only their own sessions, and records no deposit.
    $this->cashier->post('/api/v1/fees/cash-deposits', ['bank_account' => $bank, 'date' => '2026-12-07', 'amount' => '100', 'slip_no' => 'X'])->assertForbidden();
    $mine = $this->cashier->get('/api/v1/fees/closing?status=closed')->assertOk()->json();
    expect($mine['data'])->toHaveCount(1)->and($mine['meta'])->not->toHaveKey('deposits')->and($mine['meta']['all'])->toBeFalse();

    // A photo of the slip goes with it; those who see day-end closing may open it.
    // The bucket's signed address must not be from the past, so the photo goes up at the real time.
    $this->travelBack();
    $slip = uploadSlip($this->signIn(self::HOST_CHENNAI, 'priya@srividya.example'));
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 5));
    $made = $deposit(['amount' => '10000', 'slip' => $slip, 'remarks' => 'Kept ₹2,000 for change'])->assertCreated()->json('data');
    expect($made)->toMatchArray(['amount' => '10000.00', 'slip_no' => 'SBI-77812', 'slip_file' => $slip, 'deposited_on' => '2026-12-07', 'remarks' => 'Kept ₹2,000 for change']);
    $this->browser->get("/api/v1/files/{$slip}")->assertOk();
    // The same photo cannot go with a second deposit.
    $deposit(['amount' => '100', 'slip' => $slip])->assertStatus(422)->assertJsonValidationErrors('slip');

    $journal = depositJournal($this);
    expect($journal)->toHaveCount(1)->and($journal[0])->toMatch('/^07\/12\/2026 \d+ 10000\.00 0\.00, 1110 0\.00 10000\.00$/');
    $list = closing($this);
    expect($list['meta']['in_hand'][0]['amount'])->toBe('2000.00')
        ->and($list['meta']['deposits'][0])->toMatchArray(['amount' => '10000.00', 'deposited_by' => 'Priya Raghavan', 'slip_no' => 'SBI-77812']);
    $deposit(['amount' => '2000.01'])->assertStatus(422)->assertJsonValidationErrors(['amount' => 'That is more than the cash in hand, ₹2,000.00.']);
});

it('leaves a cancelled cash receipt out of what the counter should hold', function () {
    dayPay($this, '12000');
    $receipt = dayPay($this, '2000');
    $this->cashier->post("/api/v1/fees/receipts/{$receipt['id']}/cancellation", ['reason' => 'Paid twice by mistake'])->assertOk();
    $request = collect($this->browser->get('/api/v1/approvals?box=waiting')->json('data'))->firstWhere('workflow.key', 'fees.receipt_cancellation');
    $this->browser->post("/api/v1/approvals/{$request['id']}/approve", [])->assertOk();

    expect($this->cashier->get('/api/v1/fees/counter')->json('data.session.expected_cash'))->toBe('12500.00');
    closeCounter($this, ['n500' => 25])->assertOk()->assertJsonPath('data.difference', '0.00');
});

it('refuses, in the database, to change a closed session or a deposit', function () {
    dayPay($this, '12000');
    closeCounter($this, ['n500' => 25])->assertOk();
    $bank = closing($this)['meta']['in_hand'][0]['bank_accounts'][0]['id'];
    $this->browser->post('/api/v1/fees/cash-deposits', ['bank_account' => $bank, 'date' => '2026-12-07', 'amount' => '12000', 'slip_no' => 'SBI-1'])->assertCreated();

    asChennaiAccountant($this, function () {
        $session = CashierSession::query()->firstOrFail();
        expect(fn () => DB::transaction(fn () => $session->forceFill(['counted_cash' => '12400.00', 'difference_reason' => 'Recounted'])->save()))
            ->toThrow(QueryException::class, 'session_final');
        expect(fn () => DB::transaction(fn () => CashDeposit::query()->update(['amount' => '1.00'])))->toThrow(QueryException::class, 'permission denied');
        expect(fn () => DB::transaction(fn () => CashDeposit::query()->delete()))->toThrow(QueryException::class, 'permission denied');
        // An open session is closed only with its count.
        $open = CashierSession::query()->create(['cashier_user_id' => $this->priya->id, 'opened_at' => now(), 'opening_cash' => '0', 'status' => 'open']);
        expect(fn () => DB::transaction(fn () => $open->forceFill(['status' => 'closed', 'closed_at' => now()])->save()))->toThrow(QueryException::class, 'cashier_sessions_check');
    });
});

it('finds a receipt number handed out with no receipt', function () {
    dayPay($this, '12000');
    expect(controlFindings($this))->toBe([]);
    asChennaiAccountant($this, function () {
        $trust = LegalEntity::query()->where('ulid', $this->trust)->firstOrFail();
        DB::transaction(fn () => app(Sequences::class)->next(FeesServiceProvider::RECEIPT_SERIES, entity: $trust->id, period: '26-27'));
    });
    expect(controlFindings($this))->toBe(['receipt_series']);
    unset($this->setup);
});
