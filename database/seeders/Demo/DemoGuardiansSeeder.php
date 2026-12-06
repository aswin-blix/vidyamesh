<?php

namespace Database\Seeders\Demo;

use App\Modules\Guardians\Enums\Relation;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Guardians\Models\PickupPerson;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Guardians for Sri Vidya's demo students (decision 94): a father and a mother for each, named the
 * Tamil way (the child's initial is the father's first letter), the mother sharing the father's
 * mobile in about half the families. About one child in seven is a brother or sister of an
 * earlier one. One family has a child at each campus, and one Chennai father is under a custody
 * restriction. About one child in fifteen also has a pickup person, such as a grandparent or
 * the van driver (decision 95). The same every time: a fixed seed.
 */
class DemoGuardiansSeeder extends Seeder
{
    /** Fathers' first names by the letter the children carry as their initial. */
    private const FATHERS = [
        'R' => ['Rajesh', 'Ramesh', 'Ravi'], 'S' => ['Senthil', 'Suresh', 'Saravanan'], 'M' => ['Murugan', 'Mahesh', 'Manoj'],
        'K' => ['Kumar', 'Karthikeyan', 'Kannan'], 'P' => ['Prakash', 'Palani', 'Prabhu'], 'V' => ['Venkatesh', 'Vijay', 'Velu'],
        'A' => ['Anand', 'Arul', 'Ashok'], 'N' => ['Natarajan', 'Nagaraj', 'Naveen'], 'T' => ['Thirumalai', 'Thangaraj', 'Tamilarasan'],
        'G' => ['Ganesan', 'Gopal', 'Gunasekaran'], 'B' => ['Balaji', 'Babu', 'Bharathi'], 'J' => ['Jayakumar', 'Jagan', 'Joseph'],
        'E' => ['Elango', 'Ezhilarasan', 'Eswaran'], 'L' => ['Lakshmanan', 'Logesh', 'Loganathan'],
    ];

    private const MOTHERS = ['Lakshmi', 'Meena', 'Kavitha', 'Revathi', 'Sangeetha', 'Uma', 'Vijayalakshmi', 'Selvi', 'Malathi', 'Priya', 'Deepa', 'Gomathi', 'Jayanthi', 'Shanthi', 'Anitha', 'Sumathi'];

    private const OCCUPATIONS = ['Bank clerk', 'Teacher', 'Software engineer', 'Shop owner', 'Auto driver', 'Electrician', 'Nurse', 'Government employee', 'Farmer', 'Accountant', 'Tailor', 'Homemaker', 'Business', 'Mechanic'];

    /** @var array<string, int> the cross-campus family's guardians, made at Chennai and linked again at Madurai */
    private array $acrossCampuses = [];

    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }
        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        foreach (['sri-vidya-chennai' => 3131, 'sri-vidya-madurai' => 8181] as $slug => $seed) {
            $school = School::on('platform')->where('slug', $slug)->firstOrFail();
            $tenancy->run(TenantContext::school($trust->id, $school->id), function () use ($seed, $slug) {
                if (GuardianLink::query()->exists() || ! Student::query()->exists()) {
                    return;
                }
                mt_srand($seed);
                DB::connection('tenant')->transaction(fn () => $this->families($slug === 'sri-vidya-chennai'));
                mt_srand();
            });
        }
    }

    private function families(bool $chennai): void
    {
        /** @var array<string, list<array{0: Guardian, 1: Guardian}>> $byInitial families by the children's initial */
        $byInitial = [];
        /** @var array<int, int> $children by father */
        $children = [];
        $restricted = false;
        foreach (Student::query()->orderBy('admission_no')->get() as $student) {
            $initial = strtok($student->full_name, '.') ?: 'R';
            $known = array_values(array_filter($byInitial[$initial] ?? [], fn (array $f) => ($children[$f[0]->id] ?? 0) < 3));

            if (! $chennai && $initial === 'M' && $this->acrossCampuses !== [] && ! isset($this->acrossCampuses['linked'])) {
                // The trust's one family with a child at each campus.
                $father = Guardian::query()->findOrFail($this->acrossCampuses['father']);
                $mother = Guardian::query()->findOrFail($this->acrossCampuses['mother']);
                $this->acrossCampuses['linked'] = 1;
            } elseif ($known !== [] && mt_rand(1, 7) === 1) {
                [$father, $mother] = $known[mt_rand(0, count($known) - 1)];
            } else {
                [$father, $mother] = $this->parents($initial, $student);
                $byInitial[$initial][] = [$father, $mother];
                if ($chennai && $initial === 'M' && $this->acrossCampuses === []) {
                    $this->acrossCampuses = ['father' => $father->id, 'mother' => $mother->id];
                }
            }
            $children[$father->id] = ($children[$father->id] ?? 0) + 1;

            $motherFirst = mt_rand(1, 10) <= 3;
            // One Chennai father under a court order: not the primary contact, not to collect the child.
            $restrict = $chennai && ! $restricted && $student->admission_no === '0120';
            $restricted = $restricted || $restrict;
            GuardianLink::query()->create([
                'guardian_id' => $father->id, 'student_id' => $student->id, 'relation' => Relation::Father,
                'is_primary_contact' => ! $motherFirst && ! $restrict, 'is_fee_payer' => ! $restrict, 'lives_with' => ! $restrict, 'can_pickup' => ! $restrict,
                'custody_restricted' => $restrict, 'restriction_note' => $restrict ? 'Family court order of 12/09/2026: the mother has custody; the father may not collect the child.' : null,
            ]);
            if (mt_rand(1, 15) === 1) {
                // Someone else the family lets collect the child (decision 95), without a photo in the demo.
                [$name, $relation] = [['K. Pushpa', 'Grandmother'], ['M. Selvam', 'School van driver'], ['R. Kamala', 'Neighbour'], ['S. Ganesan', 'Grandfather']][mt_rand(0, 3)];
                PickupPerson::query()->create(['student_id' => $student->id, 'name' => $name, 'relation' => $relation, 'mobile' => $this->mobile()]);
            }
            GuardianLink::query()->create([
                'guardian_id' => $mother->id, 'student_id' => $student->id, 'relation' => Relation::Mother,
                'is_primary_contact' => $motherFirst || $restrict, 'is_fee_payer' => $restrict, 'lives_with' => true, 'can_pickup' => true,
            ]);
        }
    }

    /** @return array{0: Guardian, 1: Guardian} */
    private function parents(string $initial, Student $student): array
    {
        $first = self::FATHERS[$initial] ?? self::FATHERS['R'];
        $fatherInitial = array_keys(self::FATHERS)[mt_rand(0, count(self::FATHERS) - 1)];
        $mobile = $this->mobile();
        $common = [
            'language' => mt_rand(1, 10) <= 7 ? 'ta' : 'en',
            'address' => $student->address === null ? null : array_intersect_key($student->address, array_flip(['line', 'city', 'state', 'pin_code'])),
        ];
        $father = Guardian::query()->create([
            ...$common,
            'full_name' => "{$fatherInitial}. {$first[mt_rand(0, count($first) - 1)]}", 'mobile' => $mobile,
            'occupation' => self::OCCUPATIONS[mt_rand(0, count(self::OCCUPATIONS) - 2)],
            'income_band' => ['below_1l', '1l_3l', '1l_3l', '3l_5l', '3l_5l', '5l_10l', 'above_10l'][mt_rand(0, 6)],
        ]);
        $mother = Guardian::query()->create([
            ...$common,
            'full_name' => "{$initial}. ".self::MOTHERS[mt_rand(0, count(self::MOTHERS) - 1)],
            // About half the mothers share the father's number.
            'mobile' => mt_rand(0, 1) === 0 ? $mobile : $this->mobile(),
            'occupation' => self::OCCUPATIONS[mt_rand(0, count(self::OCCUPATIONS) - 1)],
        ]);

        return [$father, $mother];
    }

    private function mobile(): string
    {
        return '+91'.mt_rand(6, 9).sprintf('%09d', mt_rand(0, 999999999));
    }
}
