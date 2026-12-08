<?php

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeOpeningBalance;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;
use Tests\TestCase;

/*
| Opening fee balances, arrears and the nightly controls (decision 119, Phase 4a M3 part D):
| what students owed before the school moved to Vidyamesh is imported as dues of their current
| year and kept out of the books; earlier years' unpaid dues are shown as arrears; and each night
| what Fees put in the books is checked against the fee records.
*/

require_once __DIR__.'/FeesHelpers.php';

const OPENING_HEADERS = ['Adm No', 'Fee head', 'Description', 'Balance', 'Due date'];

beforeEach(function () {
    $this->seedPeople();
    $this->travelTo(now()->setDate(2026, 12, 7)->setTime(10, 0));
    $this->giveRoles($this->priya, $this->chennai, ['accountant', 'school_admin']);
    $this->switchModule($this->chennai, 'fees');
    $this->browser = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $this->setup = structuresSetup($this, $this->browser);
    $this->sections = asChennaiAccountant($this, fn () => Section::query()->pluck('ulid', 'name')->all());
});

/** @return array<string, mixed> the batch, checked with the columns as proposed */
function importOpening(TestCase $t, Browser $browser, array $rows): array
{
    // The bucket signs the upload with the real clock.
    $now = now();
    $t->travelBack();
    $uploader = (fn () => $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example'))->call($t);
    $bytes = app(Spreadsheets::class)->xlsx([new Sheet('Balances', [OPENING_HEADERS, ...$rows])]);
    $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $start = $uploader->post('/api/v1/files', ['category' => 'imports.source', 'name' => 'balances.xlsx', 'size' => strlen($bytes), 'type' => $type])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();
    $file = $start->json('data.id');
    $uploader->post("/api/v1/files/{$file}/confirm")->assertOk();
    $t->travelTo($now);
    $batch = $browser->post('/api/v1/imports', ['importer' => 'fee_opening_balances', 'file_id' => $file])->assertCreated()->json('data');

    return $browser->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => $batch['mapping']])->assertOk()->json('data');
}

function admissionNo(TestCase $t, string $enrollment): string
{
    return asChennaiAccountant($t, fn () => (string) StudentEnrollment::query()->where('ulid', $enrollment)->firstOrFail()->student->admission_no);
}

it('imports what students owed before, as dues kept out of the books, and refuses what does not belong', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $arjun = admitTo($b, $this->sections['A'], 'Arjun Ramesh', '2026-04-01');
    $k = admissionNo($this, $kavya);
    $a = admissionNo($this, $arjun);

    expect(collect($b->get('/api/v1/imports/importers')->assertOk()->json('data'))->firstWhere('key', 'fee_opening_balances'))
        ->toMatchArray(['label' => 'Opening fee balances']);

    $checked = importOpening($this, $b, [
        [$k, 'Tuition Fee', 'Balance of 2025-26', '12,500', '10/03/2026'],
        [$a, 'tuition fee', 'Balance of 2025-26', '4500.50', '10/02/2026'],
        [$k, 'Tuition Fee', 'balance of 2025-26', '500', '10/03/2026'],
        [$a, 'Admission Fee', 'Admission 2026', '15000', '15/06/2026'],
        ['Z/999', 'Tuition Fee', 'Balance', '100', '10/03/2026'],
    ]);
    expect($checked['mapping'])->toMatchArray(['0' => 'student', '1' => 'head', '2' => 'label', '3' => 'amount', '4' => 'due_on'])
        ->and($checked['counts'])->toMatchArray(['ok' => 2, 'error' => 3]);
    $rows = collect($b->get("/api/v1/imports/{$checked['id']}")->json('rows'))->keyBy('row_no');
    expect($rows[4]['errors'])->toBe(['label' => __('fees.import.same_as_row', ['row' => 2])])
        // The trust's books start on 01/04/2026: what fell due after that is not an opening balance.
        ->and($rows[5]['errors'])->toBe(['due_on' => __('fees.import.after_books_start', ['entity' => 'Sri Vidya Educational Trust', 'date' => '01/04/2026'])])
        ->and(array_keys($rows[6]['errors']))->toBe(['student']);

    $b->post("/api/v1/imports/{$checked['id']}/run", ['totals_confirmed' => true])->assertOk()->assertJsonPath('data.counts.imported', 2);

    // Dues of the current year, owed from the day they fell due, with no entry: they are in the books' opening balances.
    expect(demandsOf($b, $kavya))->toBe(['Tuition Fee Balance of 2025-26: 12500.00 − 0.00 = 12500.00 open none'])
        ->and(demandsOf($b, $arjun))->toBe(['Tuition Fee Balance of 2025-26: 4500.50 − 0.00 = 4500.50 open none'])
        ->and(collect($b->get("/api/v1/fees/students/{$kavya}")->json('data.demands'))->pluck('source')->all())->toBe(['opening'])
        ->and(feeJournal($this))->toBe([]);

    // The same balance again is refused.
    $again = importOpening($this, $b, [[$k, 'Tuition Fee', 'Balance of 2025-26', '12500', '10/03/2026']]);
    expect(collect($b->get("/api/v1/imports/{$again['id']}")->json('rows'))->first()['errors'])->toBe(['label' => __('fees.import.already_imported')]);

    // A payment settles it like any due, against Fees Receivable.
    pay($this, [$kavya], '2500');
    expect(paidOf($this, $kavya))->toBe(['Tuition Fee Balance of 2025-26: 2500.00 / 10000.00 part_paid'])
        ->and(moneyJournal($this))->toBe(['07/12/2026 1110 2500.00 0.00, 1410 0.00 2500.00']);
});

it('needs the books of the head\'s entity to have a start, and warns when the structures already charge the head up to that day', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $k = admissionNo($this, $kavya);
    // The transport company's books start on 01/07/2026; its basis is not chosen yet. Its bus fee is charged by a structure from April.
    $this->setup['heads']['Bus Fee'] = asChennaiAccountant($this, function () {
        $entity = LegalEntity::query()->create(['name' => 'Sri Vidya Transport Services Private Limited', 'kind' => LegalEntityKind::Company, 'books_start_on' => '2026-07-01'])->refresh();
        $bank = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => 'Indian Bank', 'branch' => 'Madurai Main', 'ifsc' => 'IDIB000M012', 'account_type' => BankAccountType::Current]);
        $bank->setNumber('6123452468');
        $bank->save();
        app(SetUpBooks::class)->run($entity);
        $bus = FeeHead::query()->where('name', 'Transport Fee')->firstOrFail()->replicate(['ulid']);
        $bus->forceFill(['name' => 'Bus Fee', 'code' => null, 'legal_entity_id' => $entity->id, 'bank_account_id' => $bank->id, 'is_optional' => false,
            'account_id' => Account::query()->where('legal_entity_id', $entity->id)->where('code', '4130')->value('id')])->save();

        return $bus->refresh()->ulid;
    });
    approvedStructure($this, 'Class 9 bus', [], [['Bus Fee', '12000', 'quarterly']]);

    $checked = importOpening($this, $b, [[$k, 'Bus Fee', 'Bus fee balance', '3000', '20/06/2026']]);
    expect(collect($b->get("/api/v1/imports/{$checked['id']}")->json('rows'))->first()['errors'])
        ->toBe(['head' => __('fees.import.books_not_started', ['entity' => 'Sri Vidya Transport Services Private Limited'])]);

    asChennaiAccountant($this, fn () => LegalEntity::query()->where('name', 'Sri Vidya Transport Services Private Limited')->firstOrFail()->update(['accounting_basis' => AccountingBasis::Accrual]));
    $checked = importOpening($this, $b, [[$k, 'Bus Fee', 'Bus fee balance', '3000', '20/06/2026']]);
    expect(collect($b->get("/api/v1/imports/{$checked['id']}")->json('rows'))->first())
        ->toMatchArray(['status' => 'warning', 'errors' => null, 'warnings' => [__('fees.import.also_from_structures', ['head' => 'Bus Fee'])]]);
});

it('takes an import back by cancelling its dues, until one is paid on', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    $k = admissionNo($this, $kavya);

    $first = importOpening($this, $b, [[$k, 'Tuition Fee', 'Balance of 2025-26', '12500', '10/03/2026']]);
    $b->post("/api/v1/imports/{$first['id']}/run", ['totals_confirmed' => true])->assertOk();
    $b->post("/api/v1/imports/{$first['id']}/rollback")->assertOk()->assertJsonPath('data.status', 'rolled_back');
    expect(demandsOf($b, $kavya))->toBe(['Tuition Fee Balance of 2025-26: 12500.00 − 0.00 = 12500.00 cancelled none'])
        ->and(asChennaiAccountant($this, fn () => FeeOpeningBalance::query()->count()))->toBe(1);

    // Imported again once taken back; paid on, it stays.
    $second = importOpening($this, $b, [[$k, 'Tuition Fee', 'Balance of 2025-26', '12500', '10/03/2026']]);
    $b->post("/api/v1/imports/{$second['id']}/run", ['totals_confirmed' => true])->assertOk()->assertJsonPath('data.counts.imported', 1);
    pay($this, [$kavya], '1000');
    $b->post("/api/v1/imports/{$second['id']}/rollback")->assertStatus(422)->assertJsonValidationErrors(['batch']);

    // The rows are kept as imported.
    expect(fn () => DB::table('fee_opening_balances')->update(['amount' => '1.00']))->toThrow(QueryException::class);
});

it('shows earlier years\' unpaid dues as arrears on the next year\'s page and in the section list', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly']]);
    pay($this, [$kavya], '30000');

    // Her place in 2027-28, as the year-end promotion makes it.
    $b->post("/api/v1/academic-years/{$this->setup['next']}/sections", ['school_class_id' => $this->setup['classes']['10'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $next = asChennaiAccountant($this, function () use ($kavya) {
        $now = StudentEnrollment::query()->where('ulid', $kavya)->firstOrFail();
        $section = Section::query()->whereHas('academicYear', fn ($q) => $q->where('name', '2027-28'))->firstOrFail();

        return StudentEnrollment::query()->create([
            'student_id' => $now->student_id, 'academic_year_id' => $section->academic_year_id, 'school_class_id' => $section->school_class_id,
            'section_id' => $section->id, 'status' => EnrollmentStatus::Enrolled, 'joined_on' => '2027-04-01',
        ])->ulid;
    });

    $page = $b->get("/api/v1/fees/students/{$next}")->assertOk()->json('data');
    expect($page['arrears']['outstanding'])->toBe('18000.00')
        ->and(collect($page['arrears']['dues'])->map(fn ($d) => "{$d['year']} {$d['head']} {$d['label']}: {$d['paid']} / {$d['outstanding']}")->all())->toBe([
            '2026-27 Tuition Fee Quarter 3: 6000.00 / 6000.00',
            '2026-27 Tuition Fee Quarter 4: 0.00 / 12000.00',
        ])
        // The year's own page has no arrears.
        ->and($b->get("/api/v1/fees/students/{$kavya}")->json('data.arrears'))->toBe(['dues' => [], 'outstanding' => '0.00']);

    $section = asChennaiAccountant($this, fn () => Section::query()->whereHas('academicYear', fn ($q) => $q->where('name', '2027-28'))->firstOrFail()->ulid);
    $list = $b->get("/api/v1/fees/students?year={$this->setup['next']}&section={$section}")->assertOk()->json('data');
    expect($list[0])->toMatchArray(['arrears' => '18000.00', 'outstanding' => '0.00']);
});

it('finds nothing at night when the books follow the fee records, and tells the books people when they do not', function () {
    $b = $this->browser;
    $kavya = admitTo($b, $this->sections['A'], 'Kavya Murugan', '2026-04-01');
    approvedStructure($this, 'Class 9', [], [['Tuition Fee', '48000', 'quarterly'], ['Admission Fee', '15000', 'annual'], ['Caution Deposit', '5000', 'annual']]);
    pay($this, [$kavya], '60000', PaymentMode::Cheque);
    expect(controlFindings($this))->toBe([]);

    // A payment whose entry was lost: nothing has fallen due, so it all goes to her advance.
    $this->app->instance(Postings::class, new class implements Postings
    {
        public function record(PostingEvent $event): ?JournalEntry
        {
            return null;
        }

        public function reverse(PostingEvent $original, CarbonImmutable $date, string $narration): ?JournalEntry
        {
            return null;
        }
    });
    pay($this, [$kavya], '13000', PaymentMode::Cheque);
    $this->app->forgetInstance(Postings::class);

    expect(controlFindings($this, run: true))->toEqualCanonicalizing([
        'advance_from_students Kavya Murugan ('.admissionNo($this, $kavya).')',
        'cheques_in_hand',
        'money_received',
    ]);
    expect(DB::connection('owner')->table('messages')->where('template_key', 'fees.controls_failed')->where('channel', 'in_app')->value('subject'))
        ->toBe('The fee records and the books differ');
});
