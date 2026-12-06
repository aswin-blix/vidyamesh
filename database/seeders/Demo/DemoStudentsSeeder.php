<?php

namespace Database\Seeders\Demo;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\EnrollmentSubject;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentMedical;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * About 600 students (decision 90): 13 in every section of Sri Vidya Chennai and 10 in every
 * section of Madurai, in 2026-27. Many joined in earlier years, in a lower class, so their admission
 * dates and numbers run back to 2014. Madurai's Tamil-medium students have their names in Tamil.
 * The same students every time: the names come from a fixed seed. Bharathi has none.
 *
 * Class lists (decision 92): every section is numbered by name, with houses taken in turn and each
 * student's subject choices (Tamil for most), except Chennai's Class 6 B, left for trying it by
 * hand. The language batches of Classes 6 to 8 hold those who chose the language; the remedial
 * class, the foundation class and the clubs hold a few students each. About one student in ten
 * has medical details (decision 95).
 */
class DemoStudentsSeeder extends Seeder
{
    /** [name, Tamil spelling] */
    private const GIRLS = [
        ['Kavya', 'காவ்யா'], ['Divya', 'திவ்யா'], ['Harini', 'ஹரிணி'], ['Ananya', 'அனன்யா'], ['Meenakshi', 'மீனாட்சி'], ['Swetha', 'ஸ்வேதா'],
        ['Nandhini', 'நந்தினி'], ['Priyadharshini', 'பிரியதர்ஷினி'], ['Sowmya', 'சௌம்யா'], ['Yazhini', 'யாழினி'], ['Kaviya', 'கவியா'], ['Abinaya', 'அபிநயா'],
        ['Deepika', 'தீபிகா'], ['Lakshmi', 'லட்சுமி'], ['Janani', 'ஜனனி'], ['Pavithra', 'பவித்ரா'], ['Sneha', 'சினேகா'], ['Varshini', 'வர்ஷினி'],
        ['Madhumitha', 'மதுமிதா'], ['Keerthana', 'கீர்த்தனா'], ['Tharani', 'தரணி'], ['Ishwarya', 'ஐஸ்வர்யா'], ['Mahalakshmi', 'மகாலட்சுமி'], ['Shalini', 'ஷாலினி'],
        ['Fathima', 'பாத்திமா'], ['Ayesha', 'ஆயிஷா'], ['Jennifer', 'ஜெனிபர்'], ['Angel', 'ஏஞ்சல்'], ['Aarthi', 'ஆர்த்தி'], ['Gayathri', 'காயத்ரி'],
    ];

    private const BOYS = [
        ['Arjun', 'அர்ஜுன்'], ['Karthik', 'கார்த்திக்'], ['Surya', 'சூர்யா'], ['Vignesh', 'விக்னேஷ்'], ['Pranav', 'பிரணவ்'], ['Harish', 'ஹரிஷ்'],
        ['Mukilan', 'முகிலன்'], ['Tamilselvan', 'தமிழ்செல்வன்'], ['Ashwin', 'அஸ்வின்'], ['Gokul', 'கோகுல்'], ['Dinesh', 'தினேஷ்'], ['Sanjay', 'சஞ்சய்'],
        ['Kishore', 'கிஷோர்'], ['Naveen', 'நவீன்'], ['Rohit', 'ரோஹித்'], ['Siddharth', 'சித்தார்த்'], ['Bharath', 'பரத்'], ['Yuvan', 'யுவன்'],
        ['Madhavan', 'மாதவன்'], ['Vetrivel', 'வெற்றிவேல்'], ['Ilango', 'இளங்கோ'], ['Saravanan', 'சரவணன்'], ['Manikandan', 'மணிகண்டன்'], ['Aravind', 'அரவிந்த்'],
        ['Mohammed Irfan', 'முகமது இர்பான்'], ['Abdul Rahman', 'அப்துல் ரகுமான்'], ['Joel', 'ஜோயல்'], ['Samuel', 'சாமுவேல்'], ['Rithvik', 'ரித்விக்'], ['Kabilan', 'கபிலன்'],
    ];

    /** A father's initial, in English and Tamil. */
    private const INITIALS = [['R', 'ரா'], ['S', 'சு'], ['M', 'மு'], ['K', 'க'], ['P', 'ப'], ['V', 'வெ'], ['A', 'அ'], ['N', 'ந'], ['T', 'த'], ['G', 'கோ'], ['B', 'பா'], ['J', 'ஜெ'], ['E', 'ஏ'], ['L', 'ல']];

    /** [area, PIN code] */
    private const AREAS = [
        'chennai' => [['T. Nagar', '600017'], ['Mylapore', '600004'], ['Adyar', '600020'], ['Ashok Nagar', '600083'], ['K. K. Nagar', '600078'], ['West Mambalam', '600033'], ['Saidapet', '600015'], ['Kodambakkam', '600024'], ['Vadapalani', '600026'], ['Velachery', '600042']],
        'madurai' => [['Anna Nagar', '625020'], ['K. K. Nagar', '625020'], ['Tallakulam', '625002'], ['S. S. Colony', '625016'], ['Thiruparankundram', '625005'], ['Simmakkal', '625001'], ['Arapalayam', '625016'], ['Villapuram', '625012']],
    ];

    private const STREETS = ['Gandhi Street', 'Nehru Street', 'Bharathiyar Road', 'Kamarajar Salai', 'Main Road', 'North Car Street', 'Temple Street', 'Pillaiyar Koil Street', '2nd Cross Street', 'Periyar Nagar 3rd Street'];

    private const MOTHER_TONGUES = ['Tamil', 'Tamil', 'Tamil', 'Tamil', 'Tamil', 'Tamil', 'Tamil', 'Telugu', 'Malayalam', 'Kannada', 'Hindi', 'Urdu'];

    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        foreach (['sri-vidya-chennai' => ['chennai', 13, 2026], 'sri-vidya-madurai' => ['madurai', 10, 7272]] as $slug => [$city, $perSection, $seed]) {
            $school = School::on('platform')->where('slug', $slug)->firstOrFail();
            $tenancy->run(TenantContext::school($trust->id, $school->id), function () use ($city, $perSection, $seed) {
                if (Student::query()->exists()) {
                    return;
                }
                mt_srand($seed);
                $this->students($city, $perSection);
                mt_srand();
            });
        }
    }

    private function students(string $city, int $perSection): void
    {
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->get()->keyBy('level');
        $lowest = (int) $classes->keys()->min();
        $people = [];
        foreach (Section::query()->with('schoolClass')->where('academic_year_id', $year->id)->get() as $section) {
            for ($i = 0; $i < $perSection; $i++) {
                $people[] = $this->person($section, $classes->all(), $lowest, $city);
            }
        }
        // Numbers follow the order of admission, as the school gave them.
        usort($people, fn (array $a, array $b) => [$a['student']['admission_date'], $a['student']['full_name']] <=> [$b['student']['admission_date'], $b['student']['full_name']]);

        // Seeders run on the owner's connection; the students and their numbers are on the tenant's.
        DB::connection('tenant')->transaction(function () use ($people, $year, $city) {
            $sequences = app(Sequences::class);
            foreach ($people as ['student' => $attributes, 'section' => $section]) {
                $student = new Student($attributes);
                $student->admission_no = $sequences->next(StudentsServiceProvider::ADMISSION_SERIES);
                $student->save();
                StudentEnrollment::query()->create([
                    'student_id' => $student->id, 'academic_year_id' => $year->id, 'school_class_id' => $section->school_class_id,
                    'section_id' => $section->id, 'stream_id' => $section->stream_id, 'status' => EnrollmentStatus::Enrolled,
                    'joined_on' => max($attributes['admission_date'], $year->starts_on->toDateString()),
                ]);
            }
            $this->classLists($year, $city === 'chennai' ? 'Class 6 B' : null);
            $this->medical();
        });
    }

    /** Medical details for about one student in ten (decision 95): the allergies and conditions a school nurse sees most. */
    private function medical(): void
    {
        $notes = [
            ['allergies' => 'Peanuts: carries an EpiPen in the school bag', 'emergency_contact' => 'Grandmother, 94440 23456'],
            ['conditions' => 'Asthma: inhaler in the school bag; avoid dusty games', 'medications' => 'Salbutamol inhaler when needed'],
            ['allergies' => 'Dust and pollen', 'conditions' => 'Seasonal wheezing'],
            ['conditions' => 'Type 1 diabetes: checks sugar before lunch', 'medications' => 'Insulin before lunch, given by the nurse', 'doctor' => 'Dr. R. Shanthi, 98410 55555'],
            ['allergies' => 'Penicillin'],
            ['vaccinations' => 'All under the national schedule; typhoid booster due'],
        ];
        foreach (Student::query()->orderBy('admission_no')->get() as $student) {
            if (mt_rand(1, 10) === 1) {
                StudentMedical::query()->create(['student_id' => $student->id, ...$this->pick($notes)]);
            }
        }
    }

    /** Roll numbers, houses, choices and batch members, as at the start of the year: no history yet. */
    private function classLists(AcademicYear $year, ?string $leaveUndone): void
    {
        $houses = House::query()->orderBy('name')->pluck('id')->all();
        foreach (Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $year->id)->get() as $section) {
            if ($section->label() === $leaveUndone) {
                continue;
            }
            $scheme = SubjectScheme::of($year->id, $section->school_class_id, $section->stream_id);
            $students = StudentEnrollment::query()->with('student')->where('section_id', $section->id)->get()
                ->sortBy(fn (StudentEnrollment $e) => mb_strtolower($e->student->full_name))->values();
            foreach ($students as $i => $enrollment) {
                $enrollment->forceFill(['roll_no' => $i + 1, 'house_id' => $houses[$i % count($houses)]])->saveQuietly();
                foreach ($scheme->groups as $key => $group) {
                    // The first of the group (Tamil before Hindi) for most.
                    $subject = mt_rand(1, 10) <= 7 ? $group['subjects'][0] : $this->pick($group['subjects']);
                    EnrollmentSubject::query()->create(['student_enrollment_id' => $enrollment->id, 'group_key' => $key, 'subject_id' => $subject->id]);
                }
            }
        }

        $enrolled = fn (int $from, int $to) => StudentEnrollment::query()->with(['schoolClass', 'choices.subject'])
            ->where('academic_year_id', $year->id)->whereHas('schoolClass', fn ($q) => $q->whereBetween('level', [$from, $to]))->get()
            ->sortBy('id')->values();
        $some = fn ($students, int $count) => $students->filter(fn () => mt_rand(1, max(1, intdiv($students->count(), $count))) === 1)->take($count);
        $join = function (string $batch, $students) use ($year) {
            $id = Batch::query()->where('academic_year_id', $year->id)->where('name', $batch)->value('id');
            foreach ($id === null ? [] : $students as $enrollment) {
                BatchStudent::query()->create(['batch_id' => $id, 'student_enrollment_id' => $enrollment->id]);
            }
        };
        foreach (['Hindi', 'Tamil'] as $language) {
            $join("Class 6-8 {$language}", $enrolled(6, 8)->filter(fn (StudentEnrollment $e) => $e->choices->contains(fn ($c) => $c->subject->name === $language)));
        }
        $join('Class 9 Maths Remedial', $some($enrolled(9, 9), 6));
        $join('NEET Foundation 9-10', $some($enrolled(9, 10), 10));
        $join('Eco Club', $some($enrolled(6, 9), 12));
        $join('Junior Robotics Club', $some($enrolled(6, 8), 10));
    }

    /**
     * One student of a section: born the year their class says, admitted in June of a year up to
     * eight years back, into the class they were then in.
     *
     * @param  array<int, SchoolClass>  $classes  by level
     * @param  int  $lowest  the level of the school's first class
     * @return array{student: array<string, mixed>, section: Section}
     */
    private function person(Section $section, array $classes, int $lowest, string $city): array
    {
        $girl = mt_rand(0, 1) === 1;
        [$given, $givenTa] = $this->pick($girl ? self::GIRLS : self::BOYS);
        [$initial, $initialTa] = $this->pick(self::INITIALS);
        $level = $section->schoolClass->level;
        $born = CarbonImmutable::parse(sprintf('%04d-%02d-%02d', 2026 - ($level + 5) - mt_rand(0, 1), mt_rand(1, 12), mt_rand(1, 28)));
        $yearsHere = mt_rand(0, min(8, $level - $lowest));
        $admitted = CarbonImmutable::parse(sprintf('%04d-06-%02d', 2026 - $yearsHere, mt_rand(1, 12)));
        $admittedClass = $classes[$level - $yearsHere] ?? $section->schoolClass;
        $tamilMedium = $section->medium === 'ta';
        [$area, $pin] = $this->pick(self::AREAS[$city]);
        $category = $this->weighted(['obc' => 68, 'sc' => 18, 'general' => 9, 'st' => 1, 'ews' => 4]);
        $religion = $this->weighted(['hindu' => 86, 'christian' => 7, 'muslim' => 7]);
        if (str_starts_with($given, 'Mohammed') || str_starts_with($given, 'Abdul') || in_array($given, ['Fathima', 'Ayesha'], true)) {
            $religion = 'muslim';
        } elseif (in_array($given, ['Joel', 'Samuel', 'Jennifer', 'Angel'], true)) {
            $religion = 'christian';
        }

        return ['section' => $section, 'student' => [
            'admission_date' => $admitted->toDateString(),
            'admitted_class_id' => $admittedClass->id,
            'full_name' => "{$initial}. {$given}",
            'name_local' => $tamilMedium || mt_rand(1, 3) === 1 ? "{$initialTa}. {$givenTa}" : null,
            'date_of_birth' => $born->toDateString(),
            'gender' => $girl ? 'female' : 'male',
            'blood_group' => mt_rand(1, 10) <= 7 ? $this->weighted(['O+' => 36, 'B+' => 30, 'A+' => 22, 'AB+' => 6, 'O-' => 2, 'B-' => 2, 'A-' => 1, 'AB-' => 1]) : null,
            'category' => $category,
            'religion' => $religion,
            'community' => match ($category) {
                'obc' => mt_rand(0, 2) === 0 ? 'MBC' : 'BC',
                'sc' => 'SC',
                'st' => 'ST',
                default => null,
            },
            'mother_tongue' => $religion === 'muslim' && mt_rand(0, 1) === 0 ? 'Urdu' : $this->pick(self::MOTHER_TONGUES),
            'aadhaar_last4' => mt_rand(1, 10) <= 8 ? sprintf('%04d', mt_rand(0, 9999)) : null,
            'apaar_id' => $level >= 1 && mt_rand(1, 10) <= 4 ? (string) mt_rand(1000, 9999).sprintf('%08d', mt_rand(0, 99999999)) : null,
            'state_student_id' => $level >= 1 ? '33'.sprintf('%014d', mt_rand(0, 99999999) * 1000 + mt_rand(0, 999)) : null,
            'is_rte' => $yearsHere === $level - $lowest && mt_rand(1, 10) === 1,
            'is_minority' => $religion !== 'hindu',
            'is_bpl' => mt_rand(1, 20) === 1,
            'is_single_girl_child' => $girl && mt_rand(1, 12) === 1,
            'cwsn_type' => mt_rand(1, 80) === 1 ? $this->pick(['specific_learning', 'low_vision', 'hearing', 'speech_language']) : null,
            'address' => [
                'city' => ucfirst($city),
                'line' => mt_rand(1, 120).', '.$this->pick(self::STREETS).', '.$area,
                'state' => '33',
                'pin_code' => $pin,
            ],
            'previous_school' => $yearsHere === 0 && $level > 1 ? ['name' => $this->pick(['Sunbeam Matriculation School', 'St. Joseph\'s Primary School', 'Government Primary School', 'Little Flower Nursery and Primary School']), 'last_class' => $classes[$level - 1]->name ?? null] : null,
        ]];
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return T
     */
    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }

    /** @param  array<string, int>  $weights */
    private function weighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return (string) array_key_first($weights);
    }
}
