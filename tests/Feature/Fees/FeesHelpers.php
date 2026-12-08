<?php

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Controls\ControlFinding;
use App\Modules\Fees\Controls\FeeControls;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Shared by the fee tests (decisions 112, 113): a year with terms, classes, the trust's books and
| its usual fee heads; a structure's body; the Principal who approves; admitting a student, an
| approved structure and a student's installments (decision 113).
*/

/** 2026-27 in three terms, 2027-28 planned, Classes 9 to 12 (Class 9 in English and Tamil medium), a Science stream, and the usual fee heads of the trust. */
function structuresSetup(TestCase $t, Browser $browser): array
{
    $terms = [
        ['name' => 'Term 1', 'starts_on' => '2026-04-01', 'ends_on' => '2026-08-31'],
        ['name' => 'Term 2', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-31'],
        ['name' => 'Term 3', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31'],
    ];
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31', 'terms' => $terms])->assertCreated()->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $next = $browser->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31', 'terms' => []])->assertCreated()->json('data.id');
    $browser->post('/api/v1/structure/classes/presets', ['from' => '9', 'to' => '12'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'code');
    // Class 9 in English and Tamil medium: the mediums a structure can name.
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['9'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['9'], 'names' => ['B'], 'medium' => 'ta'])->assertCreated();

    return (function () use ($year, $next, $classes) {
        return app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), function () use ($year, $next, $classes) {
            $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Educational Trust', 'kind' => LegalEntityKind::Trust, 'accounting_basis' => AccountingBasis::Accrual])->refresh();
            $bank = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'State Bank of India', 'branch' => 'T. Nagar', 'ifsc' => 'SBIN0001234', 'account_type' => BankAccountType::Current]);
            $bank->setNumber('30214567890');
            $bank->save();
            app(SetUpBooks::class)->run($entity);
            app(AddUsualFeeHeads::class)->add($entity->ulid, $bank->ulid, array_keys(UsualFeeHeads::all()));
            $science = Stream::query()->create(['name' => 'Science', 'code' => 'SCI']);

            return ['year' => $year, 'next' => $next, 'classes' => $classes->all(), 'science' => $science->ulid, 'heads' => FeeHead::query()->pluck('ulid', 'name')->all()];
        });
    })->call($t);
}

/** @param  list<string>  $classes  codes */
function structureBody(array $setup, string $name, array $classes, array $more = []): array
{
    return ['academic_year' => $setup['year'], 'name' => $name, 'applies_to' => [
        'classes' => array_map(fn ($c) => $setup['classes'][$c], $classes), 'streams' => [], 'mediums' => [], 'admission' => 'all', 'rte' => 'all', ...$more,
    ]];
}

function structurePrincipal(TestCase $t): Browser
{
    return (function () {
        if (! isset($this->principal)) {
            $this->principal = $this->makeUser('Meenakshi Sundaram', '9840066666');
            $this->grant($this->principal, MemberType::Staff, school: $this->chennai);
            $this->giveRoles($this->principal, $this->chennai, ['principal']);
        }

        return $this->signIn(self::HOST_CHENNAI, '9840066666');
    })->call($t);
}

/** Asks for approval and has the Principal approve it. */
function approveStructure(TestCase $t, Browser $accountant, string $structure): void
{
    $accountant->post("/api/v1/fees/structures/{$structure}/approval")->assertOk()->assertJsonPath('data.status', 'waiting');
    $principal = structurePrincipal($t);
    $request = collect($principal->get('/api/v1/approvals?box=waiting')->json('data'))->last();
    $principal->post("/api/v1/approvals/{$request['id']}/approve")->assertOk();
}

function asChennaiAccountant(TestCase $t, Closure $work): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id, userId: $this->priya->id), $work))->call($t);
}

/** Admits a student to a section of Class 9; answers the enrollment's ID. */
function admitTo(Browser $b, string $section, string $name, string $on): string
{
    $student = $b->post('/api/v1/students', ['section' => $section, 'admission_date' => $on, 'full_name' => $name, 'date_of_birth' => '2011-05-14', 'gender' => 'female'])
        ->assertCreated()->json('data.id');

    return $b->get("/api/v1/students/{$student}")->json('data.enrollments.0.id');
}

/** An approved structure with its heads: [head, amount for the year, schedule]. */
function approvedStructure(TestCase $t, string $name, array $more, array $heads): string
{
    $b = $t->browser;
    $id = $b->post('/api/v1/fees/structures', structureBody($t->setup, $name, ['9'], $more))->assertCreated()->json('data.id');
    foreach ($heads as [$head, $amount, $schedule]) {
        $b->post("/api/v1/fees/structures/{$id}/heads", ['head' => $t->setup['heads'][$head], 'amount' => $amount, 'schedule' => $schedule, 'due_day' => 10])->assertOk();
    }
    approveStructure($t, $b, $id);

    return $id;
}

/** A student's installments as "head label: charged (reason)". */
function feeLines(Browser $b, string $enrollment): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.lines'))
        ->map(fn ($l) => "{$l['head']['name']} {$l['label']}: {$l['charged']}".($l['reason'] === 'charged' ? '' : " ({$l['reason']})"))->all();
}

/** As the night's run for the school: no one signed in. */
function asNightlyRun(TestCase $t, Closure $work): mixed
{
    return (fn () => app(Tenancy::class)->run(TenantContext::school($this->chennai->organization_id, $this->chennai->id), $work))->call($t);
}

/** A student's demands as "head label: amount − adjusted = outstanding status books", cancelled ones too. */
function demandsOf(Browser $b, string $enrollment): array
{
    return collect($b->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.demands'))
        ->map(fn ($d) => "{$d['head']['name']} {$d['label']}: {$d['amount']} − {$d['adjusted']} = {$d['outstanding']} {$d['status']} {$d['books']}")->all();
}

/** The fee entries of the trust's journal: date, then each line as "code debit credit". */
function feeJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->whereIn('source_type', [(new FeeDemand)->getMorphClass(), (new DemandAdjustment)->getMorphClass()])->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

/** What the student owes in the books: Fees Receivable, debits less credits. */
function receivable(TestCase $t): string
{
    return asChennaiAccountant($t, fn () => (string) JournalLine::query()->whereHas('account', fn ($q) => $q->where('code', '1410'))->get()
        ->reduce(fn ($sum, JournalLine $l) => $sum->plus($l->debit)->minus($l->credit), BigDecimal::zero())->toScale(2));
}

/** Records a payment for students (by enrollment ID) to the trust, as the counter or the gateway would. */
function pay(TestCase $t, array $enrollments, string $amount, PaymentMode $mode = PaymentMode::Cash, array $more = []): Payment
{
    return asChennaiAccountant($t, function () use ($enrollments, $amount, $mode, $more) {
        $students = array_map(fn (string $e) => StudentEnrollment::query()->where('ulid', $e)->firstOrFail()->student, $enrollments);

        return app(Payments::class)->receive(new PaymentRequest(
            students: $students,
            entity: $more['entity'] ?? LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail(),
            amount: $amount,
            mode: $mode,
            receivedOn: $more['on'] ?? CarbonImmutable::parse(now('Asia/Kolkata')->toDateString()),
            idempotencyKey: $more['key'] ?? (string) str()->ulid(),
            bankAccountId: $more['bank'] ?? null,
            reference: array_key_exists('reference', $more) ? $more['reference'] : ($mode === PaymentMode::Cash ? null : '004512'),
            payer: $more['payer'] ?? null,
            allocate: $more['allocate'] ?? null,
        ));
    });
}

/** The trust's journal entries for payments and advances: date, then each line as "code debit credit". */
function moneyJournal(TestCase $t): array
{
    return asChennaiAccountant($t, fn () => JournalEntry::query()->with(['lines' => fn ($q) => $q->orderBy('id'), 'lines.account'])
        ->whereIn('source_type', [(new Payment)->getMorphClass(), (new StudentAdvanceEntry)->getMorphClass()])->orderBy('id')->get()
        ->map(fn (JournalEntry $e) => $e->entry_date->format('d/m/Y').' '.$e->lines->map(fn (JournalLine $l) => "{$l->account->code} {$l->debit} {$l->credit}")->implode(', '))->all());
}

/** A student's dues as "head label: paid / outstanding status". */
function paidOf(TestCase $t, string $enrollment): array
{
    return collect($t->browser->get("/api/v1/fees/students/{$enrollment}")->assertOk()->json('data.demands'))
        ->map(fn ($d) => "{$d['head']['name']} {$d['label']}: {$d['paid']} / {$d['outstanding']} {$d['status']}")->all();
}

/** @return list<string> the checks that found a difference, as "check student" */
function controlFindings(TestCase $t, bool $run = false): array
{
    return asNightlyRun($t, fn () => array_map(fn (ControlFinding $f) => trim("{$f->check} {$f->student}"),
        $run ? app(FeeControls::class)->run() : app(FeeControls::class)->check()));
}

/** The student's ID for an enrollment. */
function studentOf(TestCase $t, string $enrollment): string
{
    return asChennaiAccountant($t, fn () => StudentEnrollment::query()->where('ulid', $enrollment)->firstOrFail()->student->ulid);
}
