<?php

use App\Platform\Audit\Models\AuditLog;
use App\Platform\Sequences\Enums\ResetRule;
use App\Platform\Sequences\Models\NumberSequence;
use App\Platform\Sequences\SequenceFormat;
use App\Platform\Sequences\Sequences;
use App\Platform\Sequences\SeriesDefinition;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seedPeople();
    Sequences::define(new SeriesDefinition('test_receipt', 'Receipt numbers', new SequenceFormat('SMS/{period}/', 6), ResetRule::PerPeriod));
    Sequences::define(new SeriesDefinition('test_admission', 'Admission numbers', new SequenceFormat('ADM', 4)));
    Sequences::define(new SeriesDefinition('test_tc', 'TC numbers', new SequenceFormat('TC/{year}/', 3), ResetRule::Yearly));
});

/** Take numbers in one transaction, as a module storing a receipt would. */
function take(string $key, int $times = 1, ?string $period = null): array
{
    return DB::transaction(fn () => array_map(fn () => app(Sequences::class)->next($key, period: $period), range(1, $times)));
}

it('gives each school its own series, in the school\'s format', function () {
    $chennai = $this->inSchool($this->chennai, fn () => take('test_admission', 3));
    $madurai = $this->inSchool($this->madurai, fn () => take('test_admission'));

    expect($chennai)->toBe(['ADM0001', 'ADM0002', 'ADM0003'])
        ->and($madurai)->toBe(['ADM0001']);
});

it('starts again for each period the caller names, and needs one', function () {
    $this->inSchool($this->chennai, function () {
        expect(take('test_receipt', 2, '26-27'))->toBe(['SMS/26-27/000001', 'SMS/26-27/000002'])
            ->and(take('test_receipt', 1, '27-28'))->toBe(['SMS/27-28/000001'])
            ->and(take('test_receipt', 1, '26-27'))->toBe(['SMS/26-27/000003']);

        expect(fn () => take('test_receipt'))->toThrow(InvalidArgumentException::class);
    });
});

it('starts a yearly series again on 1 January in India, not in UTC', function () {
    $this->travelTo('2026-12-31 18:00:00'); // 23:30 IST
    $this->inSchool($this->chennai, fn () => expect(take('test_tc', 2))->toBe(['TC/2026/001', 'TC/2026/002']));

    $this->travelTo('2026-12-31 18:45:00'); // 00:15 IST on 1 January
    $this->inSchool($this->chennai, fn () => expect(take('test_tc'))->toBe(['TC/2027/001']));
});

it('gives the number back when the transaction rolls back, so the series has no gaps', function () {
    $this->inSchool($this->chennai, function () {
        try {
            DB::transaction(function () {
                app(Sequences::class)->next('test_admission');
                throw new RuntimeException('Payment failed');
            });
        } catch (RuntimeException) {
        }

        expect(take('test_admission'))->toBe(['ADM0001']);
    });
});

it('refuses to give a number outside a transaction, or for a series no module defines', function () {
    $this->inSchool($this->chennai, function () {
        expect(fn () => app(Sequences::class)->next('test_admission'))->toThrow(LogicException::class)
            ->and(fn () => take('receipt_typo'))->toThrow(InvalidArgumentException::class);
    });
});

it('holds the series locked until the transaction ends, so nobody else gets the same number', function () {
    $this->inSchool($this->chennai, function () {
        take('test_admission'); // the series row exists

        DB::transaction(function () {
            app(Sequences::class)->next('test_admission');

            // A second session, as another cashier at the same moment, cannot take the row.
            $other = DB::connection('platform');
            $other->statement("SET lock_timeout = '200ms'");
            expect(fn () => $other->select("select id from number_sequences where key = 'test_admission' for update"))
                ->toThrow(QueryException::class, 'lock timeout');
        });
    });

    DB::disconnect('platform');
});

it('never moves a counter back and never deletes one, even when asked directly', function () {
    $this->inSchool($this->chennai, function () {
        take('test_admission', 5);
        $row = NumberSequence::query()->where('key', 'test_admission')->firstOrFail();

        expect(fn () => $row->update(['next_value' => 2]))->toThrow(QueryException::class, 'never back')
            ->and(fn () => NumberSequence::query()->whereKey($row->id)->delete())->toThrow(QueryException::class, 'permission denied');
    });

    expect(fn () => DB::connection('platform')->delete('delete from number_sequences'))->toThrow(QueryException::class, 'permission denied');
});

it('lets a school admin see and change the format, and writes it to the audit log', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->inSchool($this->chennai, fn () => take('test_receipt', 4, '26-27'));
    $this->inSchool($this->madurai, fn () => take('test_receipt', 9, '26-27'));
    $this->travelTo('2026-12-05 06:00:00');

    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $list = collect($browser->get('/api/v1/number-series')->assertOk()->json('data'))->keyBy('key');

    expect($list['test_receipt'])->toMatchArray([
        'prefix' => 'SMS/{period}/', 'padding' => 6, 'reset_rule' => 'per_period',
        'example' => 'SMS/26-27/000005', 'example_period' => '26-27',
        'periods' => [['period' => '26-27', 'next_value' => 5]], // never Madurai's 10
    ])->and($list['test_admission']['example'])->toBe('ADM0001');

    $browser->put('/api/v1/number-series/test_receipt', ['prefix' => 'RCPT/{period}/', 'suffix' => null, 'padding' => 5, 'reset_rule' => 'per_period'])
        ->assertOk()
        ->assertJsonPath('data.example', 'RCPT/26-27/00005');

    $this->inSchool($this->chennai, fn () => expect(take('test_receipt', 1, '26-27'))->toBe(['RCPT/26-27/00005']));

    $entry = AuditLog::on('owner')->where('event', 'number_series.updated')->sole();
    expect($entry->old_values)->toBe(['prefix' => 'SMS/{period}/', 'padding' => 6])
        ->and($entry->new_values)->toBe(['prefix' => 'RCPT/{period}/', 'padding' => 5])
        ->and($entry->subject_label)->toBe('Receipt numbers')
        ->and($entry->school_id)->toBe($this->chennai->id);
});

it('moves a counter forward, never back', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $this->inSchool($this->chennai, fn () => take('test_receipt', 4, '26-27'));
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    // Continuing the paper receipt book: the last one written by hand was 1200.
    $browser->put('/api/v1/number-series/test_receipt/periods/26-27', ['next_value' => 1201])
        ->assertOk()->assertJsonPath('data.periods.0.next_value', 1201);
    $browser->put('/api/v1/number-series/test_receipt/periods/26-27', ['next_value' => 100])
        ->assertStatus(422)->assertJsonValidationErrors(['next_value' => __('sequences.backwards', ['next' => 1201])]);
    $browser->put('/api/v1/number-series/test_admission', ['prefix' => 'ADM', 'suffix' => '', 'padding' => 4, 'reset_rule' => 'never', 'next_value' => 50])
        ->assertOk()->assertJsonPath('data.example', 'ADM0050');
    $browser->put('/api/v1/number-series/test_admission', ['prefix' => 'ADM', 'suffix' => '', 'padding' => 4, 'reset_rule' => 'never', 'next_value' => 49])
        ->assertStatus(422);

    $this->inSchool($this->chennai, fn () => expect(take('test_receipt', 1, '26-27'))->toBe(['SMS/26-27/001201']));
    expect(AuditLog::on('owner')->where('event', 'number_series.advanced')->sole()->new_values)->toBe(['period' => '26-27', 'next_value' => 1201]);
});

it('checks what is asked for', function () {
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->put('/api/v1/number-series/test_admission', ['prefix' => '<script>', 'suffix' => '', 'padding' => 20, 'reset_rule' => 'monthly'])
        ->assertStatus(422)->assertJsonValidationErrors(['prefix', 'padding', 'reset_rule']);
    $browser->put('/api/v1/number-series/no_such_series', ['prefix' => 'X', 'suffix' => '', 'padding' => 4, 'reset_rule' => 'never'])
        ->assertNotFound();
    $browser->put('/api/v1/number-series/test_receipt/periods/26-27', ['next_value' => 5])->assertNotFound();
});

it('keeps number series from people whose role does not include them', function () {
    $this->giveRoles($this->priya, $this->chennai, ['class_teacher']);
    $browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');

    $browser->get('/api/v1/number-series')->assertForbidden();
    $browser->put('/api/v1/number-series/test_admission', ['prefix' => 'X', 'suffix' => '', 'padding' => 4, 'reset_rule' => 'never'])->assertForbidden();
});
