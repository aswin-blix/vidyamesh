<?php

use App\Modules\SchoolSetup\Models\Batch;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| The batches of each academic year (decision 85, part D).
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/** Chennai's Hindi and Physics subjects and 2026-27, active. */
function batchSetup(object $browser): array
{
    $add = fn (array $subject) => $browser->post('/api/v1/structure/subjects', $subject)->assertCreated()->json('data.id');
    $ids = ['hindi' => $add(['name' => 'Hindi', 'kind' => 'language']), 'physics' => $add(['name' => 'Physics', 'kind' => 'scholastic'])];
    $ids['year'] = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$ids['year']}/activate")->assertOk();

    return $ids;
}

it('adds batches of every kind, needs a subject for language and elective ones, and keeps names once a year', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = batchSetup($priya);
    $url = "/api/v1/academic-years/{$ids['year']}/batches";

    $priya->post($url, ['name' => 'Class 6 Hindi', 'kind' => 'language', 'subject_id' => $ids['hindi']])->assertCreated()->assertJsonPath('data.subject.name', 'Hindi');
    $priya->post($url, ['name' => 'NEET Foundation 9-10', 'kind' => 'foundation', 'subject_id' => $ids['physics']])->assertCreated();
    $priya->post($url, ['name' => 'Eco Club', 'kind' => 'club'])->assertCreated()->assertJsonPath('data.subject', null);

    $priya->post($url, ['name' => 'Class 7 Hindi', 'kind' => 'language'])
        ->assertStatus(422)->assertJsonValidationErrors(['subject_id' => __('school_setup.batches.subject_needed')]);
    $priya->post($url, ['name' => 'eco club', 'kind' => 'club'])
        ->assertStatus(422)->assertJsonValidationErrors(['name' => __('school_setup.batches.name_taken', ['name' => 'eco club'])]);
    $priya->post($url, ['name' => 'Chess', 'kind' => 'sport'])->assertStatus(422)->assertJsonValidationErrors('kind');

    $list = $priya->get('/api/v1/batches')->assertOk();
    expect(array_column($list->json('data'), 'name'))->toBe(['Class 6 Hindi', 'Eco Club', 'NEET Foundation 9-10'])
        ->and($list->json('meta.year'))->toBe($ids['year']);

    $club = $list->json('data.1.id');
    $priya->put("/api/v1/batches/{$club}", ['name' => 'Eco and Nature Club', 'kind' => 'club'])->assertOk();
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'school.batch_updated')->sole();
    expect(json_decode($log->new_values, true))->toBe(['name' => 'Eco and Nature Club'])
        ->and($log->subject_label)->toBe('Eco and Nature Club of 2026-27');

    // The subject of a batch is not archived from under it; the batch is archived instead.
    $priya->post("/api/v1/structure/subjects/{$ids['hindi']}/archive")
        ->assertStatus(422)->assertJsonValidationErrors(['item' => __('school_setup.batches.in_use', ['batch' => 'Class 6 Hindi', 'year' => '2026-27'])]);
    $hindi = $list->json('data.0.id');
    $priya->post("/api/v1/batches/{$hindi}/archive")->assertOk()->assertJsonPath('data.archived', true);
    $priya->post("/api/v1/structure/subjects/{$ids['hindi']}/archive")->assertOk();
    $priya->post("/api/v1/batches/{$club}/archive")->assertOk();
    $priya->post("/api/v1/batches/{$club}/restore")->assertOk()->assertJsonPath('data.archived', false);
});

it('copies last year\'s batches, and a closed year\'s batches never change', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = batchSetup($priya);
    $old = $ids['year'];
    foreach ([['Class 6 Hindi', 'language', $ids['hindi']], ['Eco Club', 'club', null], ['Physics Olympiad', 'elective', $ids['physics']]] as [$name, $kind, $subject]) {
        $priya->post("/api/v1/academic-years/{$old}/batches", ['name' => $name, 'kind' => $kind, 'subject_id' => $subject])->assertCreated();
    }
    $new = $priya->post('/api/v1/academic-years', ['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30'])->json('data.id');
    $priya->post("/api/v1/academic-years/{$new}/batches", ['name' => 'Eco Club', 'kind' => 'club'])->assertCreated();

    $priya->post("/api/v1/academic-years/{$new}/batches/copy", ['from' => $old])->assertOk()->assertJson(['data' => ['added' => 2, 'skipped' => 1]]);
    expect(array_column($priya->get("/api/v1/batches?year={$new}")->json('data'), 'name'))->toBe(['Class 6 Hindi', 'Eco Club', 'Physics Olympiad']);

    $priya->post("/api/v1/academic-years/{$new}/activate")->assertOk();
    $priya->post("/api/v1/academic-years/{$new}/make-current")->assertOk();
    $priya->post("/api/v1/academic-years/{$old}/close")->assertOk();
    $oldClub = collect($priya->get("/api/v1/batches?year={$old}")->json('data'))->firstWhere('name', 'Eco Club')['id'];
    $priya->put("/api/v1/batches/{$oldClub}", ['name' => 'Nature Club', 'kind' => 'club'])->assertStatus(422)->assertJsonValidationErrors(['year' => __('school_setup.year_closed')]);
    $priya->post("/api/v1/batches/{$oldClub}/archive")->assertStatus(422);

    $this->inSchool($this->chennai, function () use ($oldClub) {
        expect(fn () => DB::transaction(fn () => Batch::query()->where('ulid', $oldClub)->update(['name' => 'Nature Club'])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Batch::query()->where('name', 'Physics Olympiad')->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Batch::query()->where('name', 'Physics Olympiad')->update(['subject_id' => null])))->toThrow(QueryException::class);
    });
});

it('lets a class teacher only look, and keeps each school to itself', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = batchSetup($priya);
    $club = $priya->post("/api/v1/academic-years/{$ids['year']}/batches", ['name' => 'Eco Club', 'kind' => 'club'])->json('data.id');

    (function () {
        $meena = $this->makeUser('Meena Rajendran', email: 'meena@srividya.example');
        $this->grant($meena, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($meena, $this->chennai, ['class_teacher']);
        $this->giveRoles($this->arun, $this->coimbatore, ['principal']);
    })->call($this);
    $meena = $this->signIn(self::HOST_CHENNAI, 'meena@srividya.example');
    $meena->get('/api/v1/batches')->assertOk()->assertJsonCount(1, 'data');
    $meena->put("/api/v1/batches/{$club}", ['name' => 'Chess', 'kind' => 'club'])->assertForbidden();

    $arun = $this->signIn(self::HOST_COIMBATORE, '9988776655');
    $arun->get('/api/v1/batches')->assertOk()->assertJsonCount(0, 'data');
    $arun->put("/api/v1/batches/{$club}", ['name' => 'Chess', 'kind' => 'club'])->assertNotFound();
    $arun->post("/api/v1/academic-years/{$ids['year']}/batches", ['name' => 'Chess', 'kind' => 'club'])->assertNotFound();
});
