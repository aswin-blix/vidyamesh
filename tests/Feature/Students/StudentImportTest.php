<?php

use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

/*
| Students with their parents, from a spreadsheet (decision 104, Phase 2 M4 part A).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

const STUDENT_HEADERS = ['Adm No', 'DOA', 'Std', 'Sec', 'Name', 'DOB', 'Sex', 'Community', 'PEN', "Father's name", 'Father mobile no', "Mother's name", 'Mother mobile no', 'Remarks'];

/** Chennai's 2026-27, current, with Class 6 A and B and Class 7 A. */
function importYear(Browser $browser): void
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '7'])->assertCreated();
    $classes = collect($browser->get('/api/v1/structure/classes')->json('data'))->pluck('id', 'name');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 6'], 'names' => ['A', 'B'], 'medium' => 'en'])->assertCreated();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $classes['Class 7'], 'names' => ['A'], 'medium' => 'en'])->assertCreated();
}

/** Uploads a workbook for importing, as the browser does; returns the file's ID. */
function uploadStudents(Browser $browser, array $rows): string
{
    $bytes = app(Spreadsheets::class)->xlsx([new Sheet('Students', $rows)]);
    $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $start = $browser->post('/api/v1/files', ['category' => 'imports.source', 'name' => 'students.xlsx', 'size' => strlen($bytes), 'type' => $type])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();
    $id = $start->json('data.id');
    $browser->post("/api/v1/files/{$id}/confirm")->assertOk();

    return $id;
}

/** @return array<string, mixed> the batch after mapping as proposed */
function importStudents(Browser $browser, array $rows): array
{
    $batch = $browser->post('/api/v1/imports', ['importer' => 'students', 'file_id' => uploadStudents($browser, $rows)])->assertCreated()->json('data');

    return $browser->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => $batch['mapping']])->assertOk()->json('data');
}

it('admits students with their parents, brothers and sisters sharing them, and reports the rows it cannot take', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    importYear($priya);

    $checked = importStudents($priya, [
        STUDENT_HEADERS,
        ['', '03/06/2019', 'VI', 'a', 'Kavya M', '14/03/2015', 'Girl', 'BC', '12345678901', 'R. Murugan', '98400 12345', 'S. Lakshmi', '9840054321', ''],
        ['', '02/06/2021', 'Class 7', 'A', 'Arjun M', '02/11/2013', 'B', '', '', 'R Murugan', '+91 98400 12345', 'S. Lakshmi', '98400 54321', 'Kavya\'s brother'],
        ['SV/2018/77', '04/06/2018', '6', 'B', 'Nila Ramesh', '01/01/2014', 'F', 'SC', '', 'K. Ramesh', '9840012345', '', '', ''],
        ['', '03/06/2019', 'Class 6', 'Z', 'Divya R', '03/06/2020', 'Girl', '', '123', '', '9840099999', '', '', ''],
        ['sv/2018/77', '01/06/2020', '6', 'A', 'Bala K', '05/05/2014', 'Boy', '', '12345678901', '', '', '', '', ''],
    ]);
    expect($checked['status'])->toBe('checked')
        // "Std", "Sec", "Sex" and the parents' columns are understood; "Remarks" is left out.
        ->and($checked['mapping'])->toMatchArray(['0' => 'admission_no', '1' => 'admission_date', '2' => 'class', '3' => 'section', '4' => 'full_name', '5' => 'date_of_birth', '6' => 'gender', '9' => 'father_name', '10' => 'father_mobile'])
        ->and($checked['counts'])->toMatchArray(['ok' => 2, 'warning' => 1, 'error' => 2]);

    $rows = collect($priya->get("/api/v1/imports/{$checked['id']}")->json('rows'))->keyBy('row_no');
    expect(array_keys($rows[5]['errors']))->toEqualCanonicalizing(['section', 'date_of_birth', 'pen', 'father_name'])
        ->and(array_keys($rows[6]['errors']))->toEqualCanonicalizing(['admission_no', 'pen'])
        // K. Ramesh's number is R. Murugan's: a second guardian with it, said as a warning.
        ->and($rows[4]['warnings'])->toBe([__('students.import.guardian_number_shared', ['name' => 'K. Ramesh', 'other' => 'R. Murugan'])]);
    expect(DB::connection('owner')->table('students')->count())->toBe(0);

    $done = $priya->post("/api/v1/imports/{$checked['id']}/run")->assertOk()->json('data');
    expect($done['status'])->toBe('completed')->and($done['counts']['imported'])->toBe(3);

    $students = collect($priya->get('/api/v1/students')->json('data'))->keyBy('name');
    expect($students->keys()->sort()->values()->all())->toBe(['Arjun M', 'Kavya M', 'Nila Ramesh'])
        ->and($students['Nila Ramesh']['admission_no'])->toBe('SV/2018/77')
        ->and($students['Kavya M']['section'])->toBe('Class 6 A');
    // Kavya and Arjun share their parents.
    $family = $priya->get("/api/v1/guardians/students/{$students['Kavya M']['id']}")->json('data');
    expect(collect($family['guardians'])->pluck('guardian.full_name')->all())->toBe(['R. Murugan', 'S. Lakshmi'])
        ->and(collect($family['siblings'])->pluck('name')->all())->toBe(['Arjun M']);
    expect(DB::connection('owner')->table('guardians')->count())->toBe(3);
});

it('rolls a batch back by cancelling its students, and takes the corrected file again', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    importYear($priya);
    $rows = [STUDENT_HEADERS, ['SV/0001', '03/06/2019', 'VI', 'A', 'Kavya M', '14/03/2015', 'Girl', '', '12345678901', 'R. Murugan', '9840012345', '', '', '']];

    $first = importStudents($priya, $rows);
    $priya->post("/api/v1/imports/{$first['id']}/run")->assertOk();
    expect($priya->get('/api/v1/students')->json('meta.total'))->toBe(1);

    $priya->post("/api/v1/imports/{$first['id']}/rollback")->assertOk()->assertJsonPath('data.status', 'rolled_back');
    // Kept, cancelled, and out of every list; the parents unlinked; the numbers free again.
    expect(DB::connection('owner')->table('students')->value('status'))->toBe('cancelled')
        ->and(DB::connection('owner')->table('student_enrollments')->value('status'))->toBe('cancelled')
        ->and(DB::connection('owner')->table('guardian_student')->whereNull('ended_at')->count())->toBe(0)
        ->and($priya->get('/api/v1/students')->json('meta.total'))->toBe(0)
        ->and($priya->get('/api/v1/search?q=Kavya')->json('data'))->toBe([]);

    $again = importStudents($priya, $rows);
    expect($again['counts'])->toMatchArray(['ok' => 1, 'error' => 0]);
    $priya->post("/api/v1/imports/{$again['id']}/run")->assertOk()->assertJsonPath('data.counts.imported', 1);

    // Once a student is changed by hand, the batch is no longer undone.
    $kavya = $priya->get('/api/v1/students')->json('data.0.id');
    $enrollment = $priya->get("/api/v1/students/{$kavya}")->json('data.enrollments.0.id');
    $priya->put("/api/v1/students/enrollments/{$enrollment}", ['roll_no' => 1])->assertOk();
    $priya->post("/api/v1/imports/{$again['id']}/rollback")->assertStatus(422)->assertJsonValidationErrors('batch');
});

it('imports 600 students with their errors reported row by row, and rolls them all back (the Phase 2 exit check)', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    importYear($priya);
    $sections = [['6', 'A'], ['6', 'B'], ['7', 'A']];
    $rows = [STUDENT_HEADERS];
    for ($i = 1; $i <= 600; $i++) {
        [$class, $section] = $sections[$i % 3];
        // Every hundredth row has a section the school does not have.
        $rows[] = ['', '03/06/2019', $class, $i % 100 === 0 ? 'Q' : $section, "Student {$i}", '14/03/2014', $i % 2 === 0 ? 'Girl' : 'Boy', '', '',
            "Parent {$i}", sprintf('98%08d', $i), '', '', ''];
    }

    $checked = importStudents($priya, $rows);
    expect($checked['counts'])->toMatchArray(['total' => 600, 'ok' => 594, 'error' => 6]);
    $errors = app(Spreadsheets::class)->read((string) $priya->get("/api/v1/imports/{$checked['id']}/errors")->getContent(), 'xlsx');
    expect(array_column(array_values($errors['rows']), 14))->toBe([101, 201, 301, 401, 501, 601]);

    $priya->post("/api/v1/imports/{$checked['id']}/run")->assertOk()->assertJsonPath('data.counts.imported', 594);
    expect($priya->get('/api/v1/students')->json('meta.total'))->toBe(594);

    $priya->post("/api/v1/imports/{$checked['id']}/rollback")->assertOk();
    expect($priya->get('/api/v1/students')->json('meta.total'))->toBe(0)
        ->and(DB::connection('owner')->table('students')->where('status', '<>', 'cancelled')->count())->toBe(0);
});
