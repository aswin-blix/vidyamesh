<?php

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\FiscalPeriod;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Books\Posting\Journal;
use App\Modules\Books\Posting\Line;
use App\Modules\SchoolSetup\Actions\SaveLegalEntity;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
| The journal (decision 110): balanced, numbered by year, posted once per event, never changed
| and never added to afterwards, and kept out of locked months. The database refuses what the
| posting service would never write, so a bug or a hand-written query cannot break the books.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->entity = $this->inOrganization($this->trustA, fn () => LegalEntity::query()->create([
        'name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust, 'accounting_basis' => AccountingBasis::Accrual, 'books_start_on' => '2026-04-01',
    ])->refresh());
    inChennai($this, fn () => app(SetUpBooks::class)->run($this->entity));
});

/** Runs as Priya at the Chennai campus. */
function inChennai(TestCase $t, Closure $callback): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), $callback))->call($t);
}

/** Fees of ₹12,500 collected in cash on the day, posted for the given source and event. */
function postCash(TestCase $t, string $day = '2026-11-14', string $event = 'test.collected', string $amount = '12500.00', ?Model $source = null): JournalEntry
{
    return inChennai($t, fn () => app(Journal::class)->post((fn () => $this->entity)->call($t), CarbonImmutable::parse($day), VoucherType::Receipt, $event,
        $source ?? (fn () => $this->entity)->call($t), 'Term 2 fees, Kavya Murugan, Class 6 A', [Line::debit('cash', $amount), Line::credit('fees_receivable', $amount)]));
}

it('posts a balanced entry once per event, numbered in its year, in the open month holding its date, for the campus', function () {
    $first = postCash($this);
    expect(inChennai($this, fn () => $first->number()))->toBe('2026-27/00001')
        ->and($first->entry_date->toDateString())->toBe('2026-11-14')
        ->and($first->school_id)->toBe($this->chennai->id)
        ->and($first->posted_by)->toBe($this->priya->id)
        ->and(inChennai($this, fn () => FiscalPeriod::query()->findOrFail($first->fiscal_period_id)->name))->toBe('Nov 2026');

    $lines = inChennai($this, fn () => JournalLine::query()->with('account')->where('journal_entry_id', $first->id)->orderBy('id')->get());
    expect($lines->map(fn ($l) => [$l->account->code, $l->debit, $l->credit])->all())->toBe([['1110', '12500.00', '0.00'], ['1410', '0.00', '12500.00']]);

    // The same event again answers the same entry; another event takes the next number.
    expect(postCash($this)->id)->toBe($first->id)
        ->and(inChennai($this, fn () => postCash($this, event: 'test.second')->number()))->toBe('2026-27/00002');

    // Correcting it is a reversing entry, linked to it, once.
    $reversal = inChennai($this, fn () => app(Journal::class)->reverse($first, CarbonImmutable::parse('2026-12-01'), 'Cheque was entered as cash'));
    expect($reversal->reverses_entry_id)->toBe($first->id)->and($reversal->event_key)->toBe('test.collected.reversed')->and(inChennai($this, fn () => $reversal->number()))->toBe('2026-27/00003');
    $reversed = inChennai($this, fn () => $reversal->lines()->with('account')->orderBy('id')->get()->map(fn ($l) => [$l->account->code, $l->debit, $l->credit])->all());
    expect($reversed)->toBe([['1110', '0.00', '12500.00'], ['1410', '12500.00', '0.00']]);
    expect(inChennai($this, fn () => app(Journal::class)->reverse($first, CarbonImmutable::parse('2026-12-02'), 'Again'))->id)->toBe($reversal->id);
});

it('refuses an entry that does not balance, in the service and in the database when the transaction commits', function () {
    expect(fn () => inChennai($this, fn () => app(Journal::class)->post($this->entity, CarbonImmutable::parse('2026-11-14'), VoucherType::Receipt, 'test.bad', $this->entity, 'Short',
        [Line::debit('cash', '100.00'), Line::credit('fees_receivable', '99.99')])))->toThrow(LogicException::class, 'must balance');

    // Written by hand, past the service: the commit fails and nothing stays.
    $write = fn (array $amounts) => inChennai($this, function () use ($amounts) {
        DB::transaction(function () use ($amounts) {
            $period = FiscalPeriod::query()->where('name', 'Nov 2026')->firstOrFail();
            $entry = new JournalEntry(['legal_entity_id' => $this->entity->id, 'fiscal_year_id' => $period->fiscal_year_id, 'fiscal_period_id' => $period->id, 'entry_date' => '2026-11-14',
                'voucher_type' => VoucherType::Journal, 'event_key' => 'test.hand', 'source_type' => 'legal_entity', 'source_id' => $this->entity->id, 'narration' => 'By hand',
                'posted_by' => $this->priya->id, 'posted_at' => now()]);
            $entry->setAttribute('school_id', $this->chennai->id);
            $entry->save();
            foreach ($amounts as [$code, $debit, $credit]) {
                $line = new JournalLine(['journal_entry_id' => $entry->id, 'account_id' => Account::query()->where('code', $code)->value('id'), 'debit' => $debit, 'credit' => $credit]);
                $line->setAttribute('school_id', $this->chennai->id);
                $line->save();
            }
        });
    });
    // The check runs at the commit, so the driver's own error arrives.
    expect(fn () => $write([['1110', '100.00', '0'], ['1410', '0', '99.99']]))->toThrow(PDOException::class, 'journal_entry_unbalanced')
        ->and(fn () => $write([]))->toThrow(PDOException::class, 'journal_entry_unbalanced')
        // A line is a debit or a credit, not both and not nothing.
        ->and(fn () => $write([['1110', '100.00', '100.00'], ['1410', '0', '0']]))->toThrow(QueryException::class)
        // A group is not posted to.
        ->and(fn () => $write([['1000', '100.00', '0'], ['1410', '0', '100.00']]))->toThrow(QueryException::class, 'journal_line_account_invalid');
    expect(DB::connection('owner')->table('journal_entries')->count())->toBe(0);

    $write([['1110', '100.00', '0'], ['1410', '0', '100.00']]);
    expect(DB::connection('owner')->table('journal_entries')->value('entry_no'))->toBe(1);
});

it('never changes a posted entry, never adds lines to it later, and never deletes it, not even for the owner of the database', function () {
    $entry = postCash($this);
    $line = inChennai($this, fn () => JournalLine::query()->where('journal_entry_id', $entry->id)->firstOrFail());

    expect(fn () => inChennai($this, fn () => $entry->forceFill(['narration' => 'Changed'])->save()))->toThrow(QueryException::class)
        ->and(fn () => inChennai($this, fn () => $line->forceFill(['debit' => '1.00'])->save()))->toThrow(QueryException::class)
        ->and(fn () => inChennai($this, fn () => $entry->delete()))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('owner')->table('journal_lines')->where('id', $line->id)->update(['debit' => '1.00']))->toThrow(QueryException::class, 'journal_posted_is_final')
        ->and(fn () => DB::connection('owner')->table('journal_entries')->where('id', $entry->id)->delete())->toThrow(QueryException::class, 'journal_posted_is_final');

    // A pair of lines added later, even balanced, is refused: the entry closed with its transaction.
    expect(fn () => inChennai($this, fn () => DB::transaction(function () use ($entry) {
        foreach ([['1110', '5.00', '0'], ['1410', '0', '5.00']] as [$code, $debit, $credit]) {
            $added = new JournalLine(['journal_entry_id' => $entry->id, 'account_id' => Account::query()->where('code', $code)->value('id'), 'debit' => $debit, 'credit' => $credit]);
            $added->setAttribute('school_id', $this->chennai->id);
            $added->save();
        }
    })))->toThrow(QueryException::class, 'journal_entry_closed');

    // The number is taken from the year and never given twice.
    expect(fn () => DB::connection('owner')->table('fiscal_years')->update(['next_entry_no' => 1]))->toThrow(QueryException::class, 'fiscal_year_fixed');
    expect(DB::connection('owner')->table('journal_lines')->sum('debit'))->toBe('12500.00');
});

it('posts only into an open month of a year the books have, and only once the basis is chosen', function () {
    expect(fn () => postCash($this, '2027-04-02'))->toThrow(ValidationException::class, __('accounting.no_year_for', ['date' => '02/04/2027', 'name' => 'Sri Vidya Educational Trust']));

    DB::connection('owner')->table('fiscal_periods')->where('name', 'Apr 2026')->update(['status' => 'locked', 'locked_at' => now()]);
    expect(fn () => postCash($this, '2026-04-20'))->toThrow(ValidationException::class, __('accounting.period_locked', ['period' => 'Apr 2026']));

    // Past the service, the database says the same.
    expect(fn () => inChennai($this, fn () => DB::transaction(function () {
        $period = FiscalPeriod::query()->where('name', 'Apr 2026')->firstOrFail();
        $entry = new JournalEntry(['legal_entity_id' => $this->entity->id, 'fiscal_year_id' => $period->fiscal_year_id, 'fiscal_period_id' => $period->id, 'entry_date' => '2026-04-20',
            'voucher_type' => VoucherType::Journal, 'event_key' => 'test.hand', 'source_type' => 'legal_entity', 'source_id' => 1, 'narration' => 'By hand', 'posted_by' => $this->priya->id, 'posted_at' => now()]);
        $entry->setAttribute('school_id', $this->chennai->id);
        $entry->save();
    })))->toThrow(QueryException::class, 'journal_period_locked');

    // An entity without a basis has books, but nothing is posted to them.
    $transport = $this->inOrganization($this->trustA, fn () => LegalEntity::query()->create(['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => LegalEntityKind::Company])->refresh());
    inChennai($this, fn () => app(SetUpBooks::class)->run($transport));
    expect(fn () => inChennai($this, fn () => app(Journal::class)->post($transport, CarbonImmutable::parse('2026-11-14'), VoucherType::Receipt, 'test.bus', $transport, 'Bus fees',
        [Line::debit('cash', '1800.00'), Line::credit('fees_receivable', '1800.00')])))->toThrow(ValidationException::class, __('accounting.basis_not_chosen', ['name' => 'Sri Vidya Transport Services Private Limited']));

    // An account of another entity's books is never used.
    $theirs = inChennai($this, fn () => Account::query()->where('legal_entity_id', $transport->id)->where('code', '1110')->firstOrFail());
    expect(fn () => inChennai($this, fn () => app(Journal::class)->post($this->entity, CarbonImmutable::parse('2026-11-14'), VoucherType::Receipt, 'test.mixed', $this->entity, 'Mixed',
        [Line::debit($theirs, '10.00'), Line::credit('fees_receivable', '10.00')])))->toThrow(LogicException::class, 'not in the books');
});

it('keeps the basis for a year with entries and the start of the books once posted to', function () {
    postCash($this);
    $save = fn (array $changes) => $this->inOrganization($this->trustA, fn () => app(SaveLegalEntity::class)->handle($this->entity->refresh(), $changes));

    expect(fn () => $save(['accounting_basis' => 'cash']))->toThrow(ValidationException::class, __('school_setup.books_in_use.accounting_basis'))
        ->and(fn () => $save(['books_start_on' => '2026-06-01']))->toThrow(ValidationException::class, __('school_setup.books_in_use.books_start_on'));
    expect($this->inOrganization($this->trustA, fn () => $this->entity->refresh())->accounting_basis)->toBe(AccountingBasis::Accrual);

    // Other details still change.
    $save(['address' => '14, Bazaar Street, T. Nagar, Chennai 600017']);
    expect($this->inOrganization($this->trustA, fn () => $this->entity->refresh())->address)->toBe('14, Bazaar Street, T. Nagar, Chennai 600017');
});
