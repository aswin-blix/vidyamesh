<?php

use App\Platform\Identity\Enums\MemberType;
use Tests\Support\Browser;

/*
| Search across the school (decision 99, part E3): students and guardians, each for those who may
| see them, only in this school.
*/

beforeEach(function () {
    $this->seedPeople();
    $this->giveRoles($this->priya, $this->chennai, ['school_admin']);
});

/** Chennai's Class 6 A with Kavya Murugan (0001), Arjun Kavin (0002) and Kavya's father. */
function searchSetup(Browser $browser): void
{
    $browser->post('/api/v1/structure/classes/presets', ['from' => '6', 'to' => '6'])->assertCreated();
    $six = $browser->get('/api/v1/structure/classes')->json('data.0.id');
    $year = $browser->post('/api/v1/academic-years', ['name' => '2026-27', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30'])->json('data.id');
    $browser->post("/api/v1/academic-years/{$year}/activate")->assertOk();
    $browser->post("/api/v1/academic-years/{$year}/sections", ['school_class_id' => $six, 'names' => ['A'], 'medium' => 'en'])->assertCreated();
    $section = $browser->get('/api/v1/students/choices')->json('data.years.0.sections.0.id');
    $admit = fn (string $name, array $more = []) => $browser->post('/api/v1/students', ['section' => $section, 'admission_date' => '2026-06-01', 'date_of_birth' => '2015-03-14', 'gender' => 'female', 'full_name' => $name, ...$more])->assertCreated()->json('data.id');
    $kavya = $admit('Kavya Murugan', ['pen' => '12345678901']);
    $admit('Arjun Kavin', ['gender' => 'male']);
    $browser->post("/api/v1/guardians/students/{$kavya}", ['relation' => 'father', 'new' => ['full_name' => 'R. Murugan', 'mobile' => '98400 12345', 'language' => 'ta']])->assertCreated();
}

it('finds students and guardians by name, admission number and mobile number', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    searchSetup($priya);

    expect($priya->get('/api/v1/me')->json('data.search'))->toBe(['students', 'guardians', 'staff']);
    // The screen takes what to show from the sign-in answer too.
    $this->browser(self::HOST_CHENNAI)->post('/api/v1/auth/login', ['login' => 'priya@srividya.example', 'password' => self::PASSWORD])
        ->assertOk()->assertJsonPath('data.search', ['students', 'guardians', 'staff']);

    // Names that start with the word come first; the father is found by his name too.
    $found = $priya->get('/api/v1/search?q=kav')->assertOk()->json('data');
    expect(array_column($found, 'source'))->toBe(['students'])
        ->and(array_column($found[0]['hits'], 'title'))->toBe(['Kavya Murugan', 'Arjun Kavin'])
        ->and($found[0]['hits'][0])->toMatchArray(['subtitle' => 'Class 6 A · 0001', 'route' => ['name' => 'student', 'params' => ['id' => $found[0]['hits'][0]['id']]]]);

    $murugan = $priya->get('/api/v1/search?q=murugan')->json('data');
    expect(array_column($murugan, 'source'))->toBe(['students', 'guardians'])
        ->and($murugan[1]['hits'][0])->toMatchArray(['title' => 'R. Murugan', 'subtitle' => '+91 98400 12345 · Kavya Murugan']);

    // An exact admission number first; part of a mobile number; a PEN typed whole.
    expect($priya->get('/api/v1/search?q=0002')->json('data.0.hits.0.title'))->toBe('Arjun Kavin')
        ->and($priya->get('/api/v1/search?q=40012')->json('data.0.hits.0.title'))->toBe('R. Murugan')
        ->and($priya->get('/api/v1/search?q=12345678901')->json('data.0.hits.0.title'))->toBe('Kavya Murugan');

    // One letter finds nothing; the search is not a list of the school.
    $priya->get('/api/v1/search?q=k')->assertOk()->assertJsonPath('data', []);
});

it('searches only what the person may see, and only this school', function () {
    $priya = $this->signIn(self::HOST_CHENNAI, 'priya@srividya.example');
    searchSetup($priya);

    // The nurse finds students by name, not guardians, and not by a detail of the profile.
    $nurse = $this->makeUser('Sister Mary Joseph', '9840066666');
    $this->grant($nurse, MemberType::Staff, school: $this->chennai);
    $this->giveRoles($nurse, $this->chennai, ['nurse']);
    $mary = $this->signIn(self::HOST_CHENNAI, '9840066666');
    expect($mary->get('/api/v1/me')->json('data.search'))->toBe(['students'])
        ->and(array_column($mary->get('/api/v1/search?q=murugan')->json('data'), 'source'))->toBe(['students']);
    $mary->get('/api/v1/search?q=12345678901')->assertJsonPath('data', []);

    // Someone without a role here has nothing to search.
    $teacher = $this->makeUser('Divya Krishnan', '9840011111');
    $this->grant($teacher, MemberType::Staff, school: $this->chennai);
    $divya = $this->signIn(self::HOST_CHENNAI, '9840011111');
    expect($divya->get('/api/v1/me')->json('data.search'))->toBe([]);
    $divya->get('/api/v1/search?q=murugan')->assertOk()->assertJsonPath('data', []);

    // Madurai, a campus of the same trust, finds neither Kavya nor her father.
    $this->grant($this->priya, MemberType::Staff, school: $this->madurai);
    $this->giveRoles($this->priya, $this->madurai, ['school_admin']);
    $this->signIn(self::HOST_MADURAI, 'priya@srividya.example')->get('/api/v1/search?q=murugan')->assertOk()->assertJsonPath('data', []);
});
