<?php

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Platform\Identity\Enums\MemberType;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Browser;

/*
| Guardians (decision 94, part C): adding from the mobile number, links, siblings, the family view,
| and one guardian across the trust's campuses.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin', 'principal']);
});

/**
 * A year (active) with Class 6 A and these students in it.
 *
 * @param  array<string, string>  $students  full name => date of birth
 * @return array<string, string> student public IDs by first name
 */
function familySetup(Browser $browser, array $students): array
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
    $ids = [];
    foreach ($students as $name => $born) {
        $ids[strtok($name, ' ')] = $browser->post('/api/v1/students', [
            'section' => $section, 'admission_date' => '2026-06-01', 'full_name' => $name, 'date_of_birth' => $born, 'gender' => 'female',
        ])->assertCreated()->json('data.id');
    }

    return $ids;
}

/** @return array<string, mixed> */
function father(array $overrides = []): array
{
    return ['relation' => 'father', 'new' => ['full_name' => 'R. Murugan', 'name_local' => 'ரா. முருகன்', 'mobile' => '98400 12345', 'occupation' => 'Bank clerk', 'income_band' => '3l_5l', 'language' => 'ta'], ...$overrides];
}

it('adds a guardian from the mobile number, links the same guardian to a second child, and shows them as sisters', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = familySetup($priya, ['Kavya Murugan' => '2015-03-14', 'Nila Murugan' => '2013-08-02']);

    $priya->get('/api/v1/guardians/matches?mobile=98400%2012345')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.mobile', '+919840012345');
    $priya->get('/api/v1/guardians/matches?mobile=12345')->assertStatus(422)->assertJsonValidationErrors(['mobile' => __('guardians.mobile_invalid')]);

    // The first guardian is the primary contact; the mother, sharing his number, is made it instead.
    $priya->post("/api/v1/guardians/students/{$ids['Kavya']}", father())->assertCreated()
        ->assertJsonPath('data.guardians.0.guardian.mobile', '+919840012345')->assertJsonPath('data.guardians.0.is_primary_contact', true);
    $kavya = $priya->post("/api/v1/guardians/students/{$ids['Kavya']}", ['relation' => 'mother', 'is_primary_contact' => true, 'is_fee_payer' => true, 'new' => [
        'full_name' => 'S. Lakshmi', 'mobile' => '+91 98400-12345', 'language' => 'ta',
    ]])->assertCreated();
    expect(array_map(fn ($g) => [$g['guardian']['full_name'], $g['relation'], $g['is_primary_contact']], $kavya->json('data.guardians')))
        ->toBe([['S. Lakshmi', 'mother', true], ['R. Murugan', 'father', false]]);

    // The shared number finds both; the office links the father to Nila.
    $matches = $priya->get('/api/v1/guardians/matches?mobile=09840012345')->assertOk();
    expect(array_column($matches->json('data'), 'full_name'))->toBe(['R. Murugan', 'S. Lakshmi'])
        ->and($matches->json('data.0.children'))->toBe([['id' => $ids['Kavya'], 'name' => 'Kavya Murugan', 'admission_no' => '0001', 'section' => 'Class 6 A', 'year' => '2026-27', 'relation' => 'father']]);
    $father = $matches->json('data.0.id');
    $nila = $priya->post("/api/v1/guardians/students/{$ids['Nila']}", ['guardian' => $father, 'relation' => 'father'])->assertCreated()
        ->assertJsonPath('data.guardians.0.is_primary_contact', true)
        ->assertJsonPath('data.siblings.0.name', 'Kavya Murugan')->assertJsonPath('data.siblings.0.through', ['R. Murugan']);
    $priya->post("/api/v1/guardians/students/{$ids['Nila']}", ['guardian' => $father, 'relation' => 'father'])
        ->assertStatus(422)->assertJsonValidationErrors(['guardian' => __('guardians.already_linked', ['guardian' => 'R. Murugan', 'student' => 'Nila Murugan'])]);
    $priya->post("/api/v1/guardians/students/{$ids['Nila']}", ['relation' => 'father'])->assertStatus(422)->assertJsonValidationErrors(['guardian', 'new']);
    $priya->get("/api/v1/guardians/students/{$ids['Kavya']}")->assertOk()->assertJsonPath('data.siblings.0.name', 'Nila Murugan');

    // The family view: his children, eldest first, and their other guardian.
    $family = $priya->get("/api/v1/guardians/{$father}")->assertOk();
    expect(array_column(array_column($family->json('data.children'), 'student'), 'name'))->toBe(['Nila Murugan', 'Kavya Murugan'])
        ->and($family->json('data.others'))->toHaveCount(1)
        ->and($family->json('data.others.0'))->toMatchArray(['full_name' => 'S. Lakshmi', 'of' => [['student' => 'Kavya Murugan', 'relation' => 'mother']]]);

    $list = $priya->get('/api/v1/guardians?search=murug')->assertOk();
    expect(array_column($list->json('data'), 'full_name'))->toBe(['R. Murugan'])->and($list->json('data.0.children'))->toHaveCount(2);
    expect(array_column($priya->get('/api/v1/guardians?search=9840012345')->json('data'), 'full_name'))->toBe(['R. Murugan', 'S. Lakshmi']);

    expect(DB::connection('owner')->table('audit_logs')->where('event', 'guardian.created')->count())->toBe(2)
        ->and(DB::connection('owner')->table('audit_logs')->where('event', 'guardian_link.created')->count())->toBe(3);
});

it('needs a reason to change a mobile number, keeps custody restrictions apart, and keeps unlinked guardians as history', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = familySetup($priya, ['Kavya Murugan' => '2015-03-14']);
    $kavya = $priya->post("/api/v1/guardians/students/{$ids['Kavya']}", father())->assertCreated();
    $father = $kavya->json('data.guardians.0.guardian.id');
    $link = $kavya->json('data.guardians.0.id');
    $details = ['full_name' => 'R. Murugan', 'mobile' => '94440 55555', 'language' => 'ta'];

    $priya->put("/api/v1/guardians/{$father}", $details)->assertStatus(422)->assertJsonValidationErrors(['mobile_reason' => __('guardians.mobile_reason_needed')]);
    $priya->put("/api/v1/guardians/{$father}", [...$details, 'mobile' => '12345'])->assertStatus(422)->assertJsonValidationErrors('mobile');
    $priya->put("/api/v1/guardians/{$father}", [...$details, 'mobile_reason' => 'Father came to the office with a new SIM'])->assertOk()
        ->assertJsonPath('data.guardian.mobile', '+919444055555');
    $log = DB::connection('owner')->table('audit_logs')->where('event', 'guardian.updated')->sole();
    expect($log->reason)->toBe('Father came to the office with a new SIM')
        ->and(json_decode($log->old_values, true))->toMatchArray(['mobile' => '+919840012345']);

    // A custody restriction needs its note, and takes away primary contact and collecting.
    $link_ = ['relation' => 'father', 'is_primary_contact' => true, 'can_pickup' => true, 'custody_restricted' => true];
    $priya->put("/api/v1/guardians/links/{$link}", $link_)->assertStatus(422)->assertJsonValidationErrors(['restriction_note' => __('guardians.restriction_note_needed')]);
    $priya->put("/api/v1/guardians/links/{$link}", [...$link_, 'restriction_note' => 'Family court order of 12/09/2026: not to collect the child'])->assertOk()
        ->assertJsonPath('data.guardians.0.custody_restricted', true)->assertJsonPath('data.guardians.0.can_pickup', false)
        ->assertJsonPath('data.guardians.0.is_primary_contact', false);

    $priya->post("/api/v1/guardians/links/{$link}/end", [])->assertStatus(422)->assertJsonValidationErrors('reason');
    $ended = $priya->post("/api/v1/guardians/links/{$link}/end", ['reason' => 'Added by mistake for this child'])->assertOk()
        ->assertJsonCount(0, 'data.guardians');
    expect($ended->json('data.past.0'))->toMatchArray(['name' => 'R. Murugan', 'relation' => 'father', 'reason' => 'Added by mistake for this child', 'by' => 'Priya Raghavan']);
    $priya->put("/api/v1/guardians/links/{$link}", ['relation' => 'father'])->assertStatus(422)->assertJsonValidationErrors(['link' => __('guardians.link_ended')]);
    $priya->post("/api/v1/guardians/links/{$link}/end", ['reason' => 'Again'])->assertStatus(422);
    // Linked again: a new link, the old one stays.
    $priya->post("/api/v1/guardians/students/{$ids['Kavya']}", ['guardian' => $father, 'relation' => 'father'])->assertCreated()
        ->assertJsonCount(1, 'data.guardians')->assertJsonCount(1, 'data.past');

    // The database holds the same line.
    $this->inSchool($this->chennai, function () {
        expect(fn () => DB::transaction(fn () => GuardianLink::query()->whereNotNull('ended_at')->update(['ended_reason' => 'Changed'])))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => GuardianLink::query()->delete()))->toThrow(QueryException::class)
            ->and(fn () => DB::transaction(fn () => Guardian::query()->delete()))->toThrow(QueryException::class);
    });
});

it('keeps one guardian for the trust\'s campuses, each seeing only its own children, and none for another trust', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $chennai = familySetup($priya, ['Kavya Murugan' => '2015-03-14']);
    $father = $priya->post("/api/v1/guardians/students/{$chennai['Kavya']}", father())->assertCreated()->json('data.guardians.0.guardian.id');

    $selvi = $this->makeUser('Selvi Kannan', '9840022222', 'selvi@srividya.example');
    $this->grant($selvi, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($selvi, $this->madurai, ['school_admin']);
    $madurai = $this->signIn(self::HOST_MADURAI, 'selvi@srividya.example');
    $there = familySetup($madurai, ['Yazhini Murugan' => '2018-01-10']);

    // Madurai finds the father by his number, but not his Chennai daughter.
    $madurai->get('/api/v1/guardians/matches?mobile=9840012345')->assertOk()
        ->assertJsonPath('data.0.id', $father)->assertJsonPath('data.0.children', []);
    $madurai->post("/api/v1/guardians/students/{$there['Yazhini']}", ['guardian' => $father, 'relation' => 'father'])->assertCreated()
        ->assertJsonPath('data.siblings', []);
    expect(array_column(array_column($madurai->get("/api/v1/guardians/{$father}")->json('data.children'), 'student'), 'name'))->toBe(['Yazhini Murugan'])
        ->and(array_column(array_column($priya->get("/api/v1/guardians/{$father}")->json('data.children'), 'student'), 'name'))->toBe(['Kavya Murugan']);

    // Another trust does not see him at all.
    $this->giveRoles($this->arun, $this->coimbatore, ['school_admin']);
    $this->signIn(self::HOST_COIMBATORE, '9988776655')->get('/api/v1/guardians/matches?mobile=9840012345')->assertOk()->assertJsonCount(0, 'data');
    $this->signIn(self::HOST_COIMBATORE, '9988776655')->get("/api/v1/guardians/{$father}")->assertNotFound();
});

it('lets each role do only what the matrix gives it', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    $ids = familySetup($priya, ['Kavya Murugan' => '2015-03-14']);
    $link = $priya->post("/api/v1/guardians/students/{$ids['Kavya']}", father())->assertCreated()->json('data.guardians.0.id');

    $person = function (string $name, string $mobile, string $role) {
        $user = $this->makeUser($name, $mobile);
        $this->grant($user, MemberType::Staff, school: $this->chennai);
        $this->giveRoles($user, $this->chennai, [$role]);

        return $this->signIn(self::HOST_CHENNAI, $mobile);
    };
    $accountant = $person('Ganesh Iyer', '9840033333', 'accountant');
    $accountant->get("/api/v1/guardians/students/{$ids['Kavya']}")->assertOk();
    $accountant->post("/api/v1/guardians/students/{$ids['Kavya']}", father())->assertForbidden();
    $accountant->put("/api/v1/guardians/links/{$link}", ['relation' => 'guardian'])->assertForbidden();

    // The principal changes links but does not unlink: that is the School Admin's.
    $principal = $person('Dr. Meenakshi Sundaram', '9840044444', 'principal');
    $principal->put("/api/v1/guardians/links/{$link}", ['relation' => 'guardian'])->assertOk()->assertJsonPath('data.guardians.0.relation', 'guardian');
    $principal->post("/api/v1/guardians/links/{$link}/end", ['reason' => 'Not the father'])->assertForbidden();

    $exam = $person('Kumar Swamy', '9840055555', 'exam_controller');
    $exam->get("/api/v1/guardians/students/{$ids['Kavya']}")->assertForbidden();
});
