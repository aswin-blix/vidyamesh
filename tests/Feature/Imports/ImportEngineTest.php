<?php

use App\Platform\CustomFields\CustomFieldEntity;
use App\Platform\CustomFields\CustomFields;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use App\Platform\Imports\ImporterDefinition;
use App\Platform\Imports\Importers;
use App\Platform\Modules\Ownership;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;
use Tests\Support\CustomNote;
use Tests\Support\NoteImporter;

/*
| The import engine (decision 84), driven by a test importer of probe notes.
*/

const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
    // Probe notes stand in for students: fields seen with access.role.view, filled with access.role.manage.
    CustomFields::entity(new CustomFieldEntity('probe_note', CustomNote::class, 'custom_fields.test_entity', 'access.role.view', 'access.role.manage', 'audit.log.view'));
    Importers::define(new ImporterDefinition('test_notes', 'Notes', NoteImporter::class, 'access.role.manage'));
});

afterEach(function () {
    // The registry lives for the whole run: take the test importer out again.
    $list = new ReflectionProperty(Importers::class, 'definitions');
    $list->setValue(null, array_diff_key($list->getValue(), ['test_notes' => true]));
    Ownership::record(Importers::KIND, 'test_notes');
});

/** @param  list<list<mixed>>  $rows */
function workbook(array $rows): string
{
    return app(Spreadsheets::class)->xlsx([new Sheet('Data', $rows)]);
}

/** Uploads a file for importing as the browser does; returns its ID. */
function uploadImport(Browser $browser, string $bytes, string $name = 'students.xlsx', string $type = XLSX): string
{
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }

    $start = $browser->post('/api/v1/files', ['category' => 'imports.source', 'name' => $name, 'size' => strlen($bytes), 'type' => $type])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

const HEADERS = ['Student name', 'Mobile No', 'Date of joining', 'Fee', 'Class', 'Ward', 'Bus stop', 'Remarks'];

function studentsFile(): string
{
    return workbook([
        HEADERS,
        ['Kavya Murugan', '+91 98400 12345', '05/06/2026', '12,500', 'Class VI', 'bharathi', 'Anna Nagar', 'New'],
        ['Arjun Ramesh', '9840012345', 46174, 7250.5, 'VII', 'Tagore', '', ''],
        ['', '', '', '', '', '', '', ''],
        ['', '12345', '31/02/2026', 'abc', 'Class 9', 'Raman', '', ''],
        ['Explode', '9876501234', '01-06-26', '100', 'Six', '', '', ''],
    ]);
}

it('gives a template with the importer\'s columns, the school\'s custom fields, an example row and a help sheet', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/custom-fields/probe_note', ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text'])->assertCreated();

    $importers = $priya->get('/api/v1/imports/importers')->assertOk()->json('data');
    expect(array_column($importers, 'key'))->toContain('test_notes');

    $response = $priya->get('/api/v1/imports/importers/test_notes/template')->assertOk()->assertHeader('Content-Type', XLSX);
    $sheet = app(Spreadsheets::class)->read((string) $response->getContent(), 'xlsx');
    expect($sheet['headers'])->toBe(['Name', 'Mobile', 'Joined on', 'Opening balance', 'Class', 'House', 'Siblings', 'Hosteller', 'Email', 'Bus stop'])
        ->and(array_values($sheet['rows'])[0][0])->toBe('Kavya Murugan')
        // Text stays text: the example mobile keeps all ten digits as written.
        ->and(array_values($sheet['rows'])[0][1])->toBe('9840012345');
});

it('reads a file, proposes a mapping, checks every row without writing, and gives an error file', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/custom-fields/probe_note', ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text'])->assertCreated();

    $batch = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, studentsFile())])->assertCreated()->json('data');
    expect($batch['status'])->toBe('mapping')
        ->and($batch['counts']['total'])->toBe(4)
        ->and($batch['headers'])->toBe(HEADERS)
        // Labels and aliases matched; "Ward" and "Remarks" mean nothing to the importer yet.
        ->and($batch['mapping'])->toBe(['0' => 'name', '1' => 'mobile', '2' => 'joined_on', '3' => 'fee', '4' => 'class', '6' => 'custom_fields.bus_stop']);

    $priya->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => [0 => 'name', 1 => 'mobile', 4 => 'class', 5 => 'name']])
        ->assertStatus(422)->assertJsonValidationErrors(['mapping' => __('imports.mapping_twice', ['column' => 'Name'])]);
    $priya->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => [0 => 'name', 4 => 'class']])
        ->assertStatus(422)->assertJsonValidationErrors(['mapping' => __('imports.mapping_required', ['columns' => 'Mobile'])]);

    $mapping = ['5' => 'house'] + $batch['mapping'];
    $checked = $priya->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => $mapping])->assertOk()->json('data');
    expect($checked['status'])->toBe('checked')
        ->and($checked['counts'])->toMatchArray(['ok' => 2, 'warning' => 1, 'error' => 1])
        ->and($checked['totals'])->toBe(['fee' => '19850.50'])
        ->and(DB::connection('owner')->table('probe_notes')->count())->toBe(0);

    $rows = $priya->get("/api/v1/imports/{$batch['id']}")->assertOk()->json('rows');
    expect(array_column($rows, 'row_no'))->toBe([3, 5])
        ->and($rows[0]['warnings'])->toBe(['Same mobile number as row 2.'])
        // jsonb keeps keys in its own order: compared as a set.
        ->and($rows[1]['errors'])->toEqual([
            'name' => __('imports.value.required'), 'mobile' => __('imports.value.mobile'), 'joined_on' => __('imports.value.date'),
            'fee' => __('imports.value.decimal'), 'class' => __('imports.value.choice', ['choices' => '6, 7']), 'house' => __('imports.value.not_found', ['value' => 'Raman']),
        ]);

    $errors = app(Spreadsheets::class)->read((string) $priya->get("/api/v1/imports/{$batch['id']}/errors")->assertOk()->getContent(), 'xlsx');
    expect($errors['headers'])->toBe([...HEADERS, __('imports.error_file.row'), __('imports.error_file.fix')])
        ->and(array_values($errors['rows']))->toHaveCount(1)
        ->and(array_values($errors['rows'])[0][8])->toBe(5)
        ->and(array_values($errors['rows'])[0][9])->toStartWith('Name: '.__('imports.value.required'));
});

it('imports the good rows on confirmed totals, keeps going past a failure, and remembers the mapping', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/custom-fields/probe_note', ['key' => 'bus_stop', 'label' => 'Bus stop', 'type' => 'text'])->assertCreated();
    $batch = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, studentsFile())])->json('data');
    $priya->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => ['5' => 'house'] + $batch['mapping']])->assertOk();

    $priya->post("/api/v1/imports/{$batch['id']}/run")->assertStatus(422)->assertJsonValidationErrors(['totals_confirmed' => __('imports.confirm_totals')]);
    $done = $priya->post("/api/v1/imports/{$batch['id']}/run", ['totals_confirmed' => true])->assertOk()->json('data');
    expect($done['status'])->toBe('completed')
        ->and($done['counts'])->toMatchArray(['imported' => 2, 'failed' => 1]);

    $notes = DB::connection('owner')->table('probe_notes')->orderBy('id')->get();
    expect($notes->pluck('body')->all())->toBe(['Kavya Murugan', 'Arjun Ramesh'])
        ->and(json_decode((string) $notes[0]->custom_fields, true))->toBe(['bus_stop' => 'Anna Nagar']);
    expect($priya->get("/api/v1/imports/{$batch['id']}?rows=failed")->json('rows.0'))->toMatchArray(['row_no' => 6, 'status' => 'failed', 'errors' => ['row' => __('imports.row_failed')]]);

    $audit = DB::connection('owner')->table('audit_logs')->where('event', 'import.completed')->sole();
    expect(json_decode($audit->new_values, true))->toMatchArray(['importer' => 'test_notes', 'file' => 'students.xlsx', 'imported' => 2, 'failed' => 1, 'skipped' => 1]);

    // The next file with the same headers gets the school's own mapping, "Ward" included.
    $next = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, studentsFile(), 'more.xlsx')])->json('data');
    expect($next['mapping'])->toMatchArray(['5' => 'house']);
});

it('rolls a batch back as a whole, but not once a record it made is in use', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $batch = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, workbook([
        ['Name', 'Mobile', 'Class'], ['Kavya Murugan', '9840012345', '6'], ['Arjun Ramesh', '9840054321', '7'],
    ]))])->json('data');
    $priya->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => $batch['mapping']])->assertOk();
    $priya->post("/api/v1/imports/{$batch['id']}/run")->assertOk()->assertJsonPath('data.counts.imported', 2);

    DB::connection('owner')->table('probe_notes')->where('body', 'Arjun Ramesh')->update(['body' => 'Arjun Ramesh [used]']);
    $priya->post("/api/v1/imports/{$batch['id']}/rollback")->assertStatus(422)->assertJsonValidationErrors(['batch' => __('imports.in_use', ['rows' => '3'])]);
    expect(DB::connection('owner')->table('probe_notes')->count())->toBe(2);

    DB::connection('owner')->table('probe_notes')->where('body', 'Arjun Ramesh [used]')->update(['body' => 'Arjun Ramesh']);
    $priya->post("/api/v1/imports/{$batch['id']}/rollback")->assertOk()->assertJsonPath('data.status', 'rolled_back');
    expect(DB::connection('owner')->table('probe_notes')->count())->toBe(0)
        ->and(DB::connection('owner')->table('import_rows')->pluck('status')->unique()->all())->toBe(['rolled_back'])
        ->and(DB::connection('owner')->table('audit_logs')->where('event', 'import.rolled_back')->count())->toBe(1);
    $priya->post("/api/v1/imports/{$batch['id']}/rollback")->assertStatus(422)->assertJsonValidationErrors(['batch' => __('imports.wrong_step')]);
});

it('fails a batch whose file cannot be read, and keeps imports to those allowed, in their own school', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $broken = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, workbook([[], []]))])->assertCreated()->json('data');
    expect($broken)->toMatchArray(['status' => 'failed', 'failure' => __('imports.file_empty')]);

    $good = $priya->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => uploadImport($priya, workbook([['Name', 'Mobile', 'Class'], ['Kavya', '9840012345', '6']]))])->json('data.id');

    // Someone else's upload cannot start a batch.
    $karthik = $this->makeUser('Karthik Subramanian', email: 'karthik@srividya.example');
    $this->grant($karthik, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($karthik, $this->chennai, ['principal']);
    $principal = $this->signIn(self::HOST_CHENNAI, 'karthik@srividya.example');
    $file = uploadImport($priya, workbook([['Name'], ['x']]));
    $principal->post('/api/v1/imports', ['importer' => 'test_notes', 'file_id' => $file])->assertStatus(422)->assertJsonValidationErrors(['file_id' => __('imports.file_not_yours')]);

    $vp = $this->makeUser('Meena Venkatesh', '9840033333');
    $this->grant($vp, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($vp, $this->chennai, ['vice_principal']);
    $this->signIn(self::HOST_CHENNAI, '9840033333')->get("/api/v1/imports/{$good}")->assertForbidden();

    $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get("/api/v1/imports/{$good}")->assertNotFound();
    $arun->get('/api/v1/imports')->assertOk()->assertJsonCount(0, 'data');
    $priya->post('/api/v1/imports', ['importer' => 'payroll', 'file_id' => $file])->assertNotFound();
});
