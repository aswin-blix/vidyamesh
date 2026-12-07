<?php

use App\Platform\Imports\Files\Sheet;
use App\Platform\Imports\Files\Spreadsheets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Browser;

/*
| Staff from a spreadsheet (decision 105, Phase 2 M4 part B).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

const STAFF_HEADERS = ['Emp No', 'Name', 'Sex', 'DOB', 'Mobile No', 'Type', 'Cadre', 'Post', 'Dept', 'DOJ', 'PV date', 'Aadhaar No'];

/** @return array<string, mixed> the batch after mapping as proposed */
function importStaffFile(Browser $browser, array $rows): array
{
    $bytes = app(Spreadsheets::class)->xlsx([new Sheet('Staff', $rows)]);
    $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    $client = Storage::disk('files')->getClient();
    $bucket = config('filesystems.disks.files.bucket');
    if (! $client->doesBucketExistV2($bucket)) {
        $client->createBucket(['Bucket' => $bucket]);
    }
    $start = $browser->post('/api/v1/files', ['category' => 'imports.source', 'name' => 'staff.xlsx', 'size' => strlen($bytes), 'type' => $type])->assertCreated();
    Http::withHeaders($start->json('upload.headers'))->withBody($bytes, $type)->put($start->json('upload.url'))->throw();
    $file = $start->json('data.id');
    $browser->post("/api/v1/files/{$file}/confirm")->assertOk();
    $batch = $browser->post('/api/v1/imports', ['importer' => 'staff', 'file_id' => $file])->assertCreated()->json('data');

    return $browser->put("/api/v1/imports/{$batch['id']}/mapping", ['mapping' => $batch['mapping']])->assertOk()->json('data');
}

it('adds staff with their department and designation, and reports the rows it cannot take', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $priya->post('/api/v1/staff-lists/departments/usual', ['keys' => ['Mathematics', 'Science', 'Transport']])->assertCreated();
    $priya->post('/api/v1/staff-lists/designations/usual', ['keys' => ['TGT', 'PGT', 'Driver']])->assertCreated();
    $priya->post('/api/v1/staff', ['full_name' => 'K. Revathi', 'gender' => 'female', 'staff_type' => 'teaching', 'joined_on' => '2012-06-01', 'employee_code' => 'E001', 'mobile' => '9840077777'])->assertCreated();

    $checked = importStaffFile($priya, [
        STAFF_HEADERS,
        ['E101', 'S. Lakshmi', 'F', '21/07/1985', '98400 22334', 'Teaching', 'TGT', 'TGT', 'Mathematics', '02/06/2014', '14/08/2014', '1234'],
        ['', 'M. Raja', 'Male', '', '9840077777', 'Non-teaching', 'PGT', 'Driver', 'Transport', '01/06/2020', '', ''],
        ['e001', 'A. Arul', 'M', '', '', 'Teaching', '', 'PGT', 'Science', '01/06/2019', '', ''],
        ['E102', 'R. Geetha', 'F', '01/01/2000', '', 'Teaching', '', 'PGT', 'Science', '01/06/1999', '', '12345'],
        ['E103', 'V. Kannan', 'M', '', '', 'Teaching', '', 'PGT', 'Physics', '01/06/2019', '', ''],
    ]);
    expect($checked['mapping'])->toMatchArray(['0' => 'employee_code', '1' => 'full_name', '2' => 'gender', '4' => 'mobile', '5' => 'staff_type', '6' => 'classification', '7' => 'designation', '8' => 'department', '9' => 'joined_on', '10' => 'police_verified_on', '11' => 'aadhaar'])
        ->and($checked['counts'])->toMatchArray(['ok' => 1, 'warning' => 1, 'error' => 3]);

    $rows = collect($priya->get("/api/v1/imports/{$checked['id']}")->json('rows'))->keyBy('row_no');
    // Raja: the number of K. Revathi on the staff, and a classification a driver does not have.
    expect($rows[3]['warnings'])->toBe([__('staff.import.classification_dropped'), __('staff.import.same_mobile_here', ['name' => 'K. Revathi'])])
        ->and(array_keys($rows[4]['errors']))->toBe(['employee_code'])
        ->and(array_keys($rows[5]['errors']))->toEqualCanonicalizing(['date_of_birth', 'aadhaar'])
        // A department the school does not have is not made up.
        ->and($rows[6]['errors'])->toBe(['department' => __('imports.value.not_found', ['value' => 'Physics'])]);

    $priya->post("/api/v1/imports/{$checked['id']}/run")->assertOk()->assertJsonPath('data.counts.imported', 2);
    $staff = collect($priya->get('/api/v1/staff?search=')->json('data'))->keyBy('name');
    expect($staff['S. Lakshmi'])->toMatchArray(['employee_code' => 'E101', 'designation' => 'TGT', 'department' => 'Mathematics'])
        ->and($staff['M. Raja'])->toMatchArray(['employee_code' => '001', 'designation' => 'Driver', 'staff_type' => 'non_teaching']);
    $lakshmi = $priya->get("/api/v1/staff/{$staff['S. Lakshmi']['id']}")->json('data');
    expect($lakshmi)->toMatchArray(['classification' => 'tgt', 'police_verified_on' => '2014-08-14', 'aadhaar_last4' => '1234']);
});

it('takes a staff import back by cancelling its records, unless one has been given work since', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $rows = [STAFF_HEADERS, ['E101', 'S. Lakshmi', 'F', '', '9840022334', 'Teaching', 'TGT', '', '', '02/06/2014', '', '']];

    $first = importStaffFile($priya, $rows);
    $priya->post("/api/v1/imports/{$first['id']}/run")->assertOk();
    $priya->post("/api/v1/imports/{$first['id']}/rollback")->assertOk()->assertJsonPath('data.status', 'rolled_back');
    expect(DB::connection('owner')->table('staff')->value('status'))->toBe('cancelled')
        ->and($priya->get('/api/v1/staff?status=all')->json('meta.total'))->toBe(0)
        ->and($priya->get('/api/v1/search?q=Lakshmi')->json('data'))->toBe([]);

    // The corrected file takes the same employee number again.
    $again = importStaffFile($priya, $rows);
    $priya->post("/api/v1/imports/{$again['id']}/run")->assertOk()->assertJsonPath('data.counts.imported', 1);
    $id = $priya->get('/api/v1/staff')->json('data.0.id');
    $priya->post("/api/v1/staff/{$id}/qualifications", ['kind' => 'teaching_eligibility', 'title' => 'B.Ed'])->assertCreated();
    $priya->post("/api/v1/imports/{$again['id']}/rollback")->assertStatus(422)->assertJsonValidationErrors('batch');
});
