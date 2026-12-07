<?php

namespace Database\Seeders\Demo;

use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Staff\Actions\SaveAllocations;
use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\Designation;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Models\TeachingAllocation;
use App\Modules\Staff\StaffServiceProvider;
use App\Modules\Staff\Support\UsualLists;
use App\Platform\Identity\Store\UserDirectory;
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
 * Staff (decision 100): the usual departments and designations, and the staff of Sri Vidya
 * Chennai (34 working, one relieved) and Madurai (24): the principal, a vice principal, an academic coordinator,
 * teachers of each subject with their classification, office staff, drivers and security.
 * Chennai's principal is Meenakshi Sundaram, the demo principal. Teachers report to the vice
 * principal, everyone else to the principal. One Chennai teacher was relieved this year.
 * The same staff every time: the names come from a fixed seed. Bharathi has none.
 *
 * Part B (decision 101): every teacher has a degree in their subject and B.Ed (with CTET for
 * some), and about half a training of this year with its hours; about four in five are police
 * verified, so a few show under "Police verification not done"; most have the last four digits
 * of Aadhaar; the principal and the office staff have PAN and a bank account. No documents: they
 * need files.
 *
 * Part C (decision 102): in 2026-27 every section has a class teacher while teachers last (primary
 * and pre-primary teachers for the youngest), and its subjects a teacher of the matching
 * department; each language batch has a language teacher, the other batches someone. Chennai's
 * Class 6 B is left for trying it by hand.
 *
 * Part D (decision 103): at Chennai the demo people who work there have their staff records and
 * their sign-ins linked: Meenakshi Sundaram (Principal), Karthik Subramanian (Accountant), Mary
 * Joseph (Nurse) and Divya Krishnan, a Languages teacher and class teacher, who sees only the
 * students she teaches.
 */
class DemoStaffSeeder extends Seeder
{
    private const WOMEN = ['Lakshmi', 'Revathi', 'Kalaivani', 'Sumathi', 'Bhuvaneswari', 'Geetha', 'Malathi', 'Vasanthi', 'Chitra', 'Jayanthi', 'Padmini', 'Uma', 'Saranya', 'Nirmala', 'Kavitha', 'Amudha', 'Selvi', 'Mary Josephine', 'Shanthi', 'Rajeswari', 'Hemalatha', 'Anitha'];

    private const MEN = ['Senthil Kumar', 'Ramesh', 'Murugan', 'Balasubramanian', 'Ganesan', 'Venkatesan', 'Prakash', 'Ravi Shankar', 'Elango', 'Sivakumar', 'Arul', 'Kannan', 'Rajendran', 'Anbalagan', 'Mohammed Ismail', 'Selvaraj', 'Thangaraj', 'Joseph', 'Muthu', 'Ilayaraja'];

    private const INITIALS = ['R', 'S', 'M', 'K', 'P', 'V', 'A', 'N', 'T', 'G', 'B', 'J', 'E', 'L'];

    /**
     * [designation, department, teaching, classification, count, gender: f, m or any]
     *
     * @var list<array{0: string, 1: ?string, 2: bool, 3: ?string, 4: int, 5: string}>
     */
    private const ROLES = [
        ['Vice Principal', 'Administration', true, 'pgt', 1, 'any'],
        ['Academic Coordinator', 'Administration', true, 'pgt', 1, 'f'],
        ['PGT', 'Mathematics', true, 'pgt', 2, 'any'],
        ['PGT', 'Science', true, 'pgt', 3, 'any'],
        ['PGT', 'Languages', true, 'pgt', 2, 'any'],
        ['PGT', 'Computer Science', true, 'pgt', 1, 'any'],
        ['TGT', 'Mathematics', true, 'tgt', 2, 'any'],
        ['TGT', 'Science', true, 'tgt', 2, 'any'],
        ['TGT', 'Social Science', true, 'tgt', 2, 'any'],
        ['TGT', 'Languages', true, 'tgt', 3, 'any'],
        ['PRT', 'Pre-primary', true, 'prt', 3, 'f'],
        ['NTT', 'Pre-primary', true, 'ntt', 1, 'f'],
        ['Physical Education Teacher', 'Physical Education', true, 'other', 1, 'm'],
        ['Librarian', 'Library', false, null, 1, 'any'],
        ['Office Superintendent', 'Administration', false, null, 1, 'm'],
        ['Accountant', 'Accounts', false, null, 1, 'any'],
        ['Office Assistant', 'Administration', false, null, 1, 'f'],
        ['Nurse', 'Administration', false, null, 1, 'f'],
        ['Driver', 'Transport', false, null, 2, 'm'],
        ['Security Guard', 'Security', false, null, 1, 'm'],
    ];

    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $schools = [
            'sri-vidya-chennai' => ['Meenakshi Sundaram', 'f', 1, 3141, ['600017', 'Chennai']],
            'sri-vidya-madurai' => ['R. Chandrasekaran', 'm', 0, 2718, ['625020', 'Madurai']],
        ];
        foreach ($schools as $slug => [$principal, $gender, $extraTeachers, $seed, $place]) {
            $school = School::on('platform')->where('slug', $slug)->firstOrFail();
            $tenancy->run(TenantContext::school($trust->id, $school->id), function () use ($principal, $gender, $extraTeachers, $seed, $place, $slug) {
                if (Staff::query()->exists()) {
                    return;
                }
                mt_srand($seed);
                DB::connection('tenant')->transaction(fn () => $this->staff($principal, $gender, $extraTeachers, $place, $slug === 'sri-vidya-chennai'));
                mt_srand();
            });
        }
    }

    /** @param  array{0: string, 1: string}  $place */
    private function staff(string $principalName, string $principalGender, int $extraTeachers, array $place, bool $chennai): void
    {
        $departments = [];
        foreach (UsualLists::of('departments') as $name) {
            $departments[$name] = Department::query()->create(['name' => $name]);
        }
        $designations = [];
        foreach (UsualLists::of('designations') as $name) {
            $designations[$name] = Designation::query()->create(['name' => $name]);
        }
        $sequences = app(Sequences::class);
        $used = [];
        $add = function (string $name, string $gender, string $designation, ?string $department, bool $teaching, ?string $classification, ?Staff $manager) use ($designations, $departments, $sequences, $place): Staff {
            $joined = CarbonImmutable::parse(sprintf('%d-%02d-%02d', mt_rand(2008, 2025), mt_rand(5, 6), mt_rand(1, 20)));
            $born = CarbonImmutable::parse(sprintf('%d-%02d-%02d', mt_rand(1968, 1998), mt_rand(1, 12), mt_rand(1, 28)));

            return Staff::query()->create([
                'employee_code' => $sequences->next(StaffServiceProvider::EMPLOYEE_SERIES),
                'full_name' => $name,
                'gender' => $gender,
                'date_of_birth' => $born->min($joined->subYears(21))->toDateString(),
                'mobile' => '+919'.mt_rand(100000000, 999999999),
                'staff_type' => $teaching ? 'teaching' : 'non_teaching',
                'classification' => $classification,
                'department_id' => $department === null ? null : $departments[$department]->id,
                'designation_id' => $designations[$designation]->id,
                'reports_to_staff_id' => $manager?->id,
                'joined_on' => $joined->toDateString(),
                'confirmed_on' => $joined->addYear()->toDateString(),
                'address' => ['city' => $place[1], 'state' => '33', 'pin_code' => $place[0]],
            ]);
        };
        $person = function (string $want) use (&$used): array {
            for ($tries = 0; $tries < 100; $tries++) {
                $gender = $want === 'any' ? (mt_rand(0, 1) === 0 ? 'f' : 'm') : $want;
                $pool = $gender === 'f' ? self::WOMEN : self::MEN;
                $name = self::INITIALS[mt_rand(0, count(self::INITIALS) - 1)].'. '.$pool[mt_rand(0, count($pool) - 1)];
                if (! isset($used[$name])) {
                    $used[$name] = true;

                    return [$name, $gender === 'f' ? 'female' : 'male'];
                }
            }
            throw new RuntimeException('Ran out of demo staff names.');
        };

        $principal = $add($principalName, $principalGender === 'f' ? 'female' : 'male', 'Principal', 'Administration', true, 'pgt', null);
        $used[$principalName] = true;
        $vice = null;
        foreach (self::ROLES as [$designation, $department, $teaching, $classification, $count, $gender]) {
            $count += $designation === 'TGT' && $department === 'Languages' ? $extraTeachers : 0;
            // Madurai is the smaller campus.
            $count = $chennai ? $count : max(1, $count - ($count > 1 ? 1 : 0));
            for ($i = 0; $i < $count; $i++) {
                [$name, $sex] = $person($gender);
                $member = $add($name, $sex, $designation, $department, $teaching, $classification, $teaching && $vice !== null ? $vice : $principal);
                if ($designation === 'Vice Principal') {
                    $vice = $member;
                }
            }
        }

        if ($chennai) {
            $this->demoPeople();
        }
        $this->compliance();
        $this->teaching($chennai);

        if ($chennai) {
            [$name, $sex] = $person('f');
            $left = $add($name, $sex, 'PRT', 'Pre-primary', true, 'prt', $vice);
            $left->forceFill(['status' => StaffStatus::Relieved, 'relieved_on' => '2026-05-31', 'relieving_reason' => 'Moved to Bengaluru with her family'])->save();
        }
    }

    /** Qualifications, police verification, Aadhaar's last digits, and PAN and bank for some (decision 101). */
    private function compliance(): void
    {
        $subjects = ['Mathematics' => 'Mathematics', 'Science' => 'Physics', 'Languages' => 'Tamil', 'Social Science' => 'History', 'Computer Science' => 'Computer Science', 'Pre-primary' => 'Child Development', 'Physical Education' => 'Physical Education', 'Administration' => 'Education'];
        $universities = ['University of Madras', 'Madurai Kamaraj University', 'Bharathidasan University', 'Annamalai University', 'Tamil Nadu Teachers Education University'];
        foreach (Staff::query()->with(['department', 'designation'])->orderBy('id')->get() as $i => $member) {
            if ($member->staff_type->value === 'teaching') {
                $subject = $subjects[$member->department->name ?? 'Administration'] ?? 'Education';
                $post = in_array($member->classification?->value, ['pgt'], true);
                $year = (int) $member->joined_on->format('Y') - mt_rand(2, 5);
                StaffQualification::query()->create(['staff_id' => $member->id, 'kind' => 'degree', 'title' => ($post ? 'M.Sc ' : 'B.Sc ').$subject, 'institution' => $universities[mt_rand(0, count($universities) - 1)], 'year' => $year]);
                StaffQualification::query()->create(['staff_id' => $member->id, 'kind' => 'teaching_eligibility', 'title' => 'B.Ed', 'institution' => $universities[4], 'year' => $year + 1]);
                if (mt_rand(1, 3) === 1) {
                    StaffQualification::query()->create(['staff_id' => $member->id, 'kind' => 'teaching_eligibility', 'title' => mt_rand(0, 1) === 0 ? 'CTET Paper II' : 'TNTET Paper II', 'year' => $year + 2]);
                }
                if (mt_rand(0, 1) === 0) {
                    StaffQualification::query()->create(['staff_id' => $member->id, 'kind' => 'training', 'title' => ['CBSE capacity building: competency-based assessment', 'First aid and child safety', 'POCSO awareness'][mt_rand(0, 2)], 'year' => 2026, 'hours' => [6, 8, 12][mt_rand(0, 2)]]);
                }
            }
            if (mt_rand(1, 5) <= 4) {
                $member->police_verified_on = $member->joined_on->addDays(mt_rand(10, 60));
            }
            if (mt_rand(1, 10) <= 8) {
                $member->aadhaar_last4 = sprintf('%04d', mt_rand(0, 9999));
            }
            if (in_array($member->designation?->name, ['Principal', 'Accountant', 'Office Superintendent', 'Office Assistant'], true)) {
                $pan = chr(65 + mt_rand(0, 25)).chr(65 + mt_rand(0, 25)).chr(65 + mt_rand(0, 25)).'P'.chr(65 + mt_rand(0, 25)).sprintf('%04d', mt_rand(1000, 9999)).chr(65 + mt_rand(0, 25));
                $member->setFinancial($pan, (string) mt_rand(10000000000, 99999999999), 'SBIN000'.sprintf('%04d', mt_rand(1000, 9999)), 'State Bank of India');
            }
            $member->save();
        }
    }

    /** Class teachers, subject teachers and batch teachers for the current year (decision 102). */
    private function teaching(bool $chennai): void
    {
        $year = AcademicYear::query()->where('is_current', true)->first();
        if ($year === null) {
            return;
        }
        $teachers = Staff::query()->working()->where('staff_type', 'teaching')->with(['department', 'designation'])->orderBy('id')->get()
            ->reject(fn (Staff $s) => in_array($s->designation?->name, ['Principal', 'Vice Principal', 'Academic Coordinator'], true))->values();
        $byDepartment = $teachers->groupBy(fn (Staff $s) => $s->department->name ?? '');
        $turn = [];
        $next = function (string $department) use ($byDepartment, $teachers, &$turn): Staff {
            $pool = $byDepartment->get($department) ?? $teachers->filter(fn (Staff $s) => in_array($s->classification?->value, ['tgt', 'pgt'], true))->values();
            $turn[$department] = ($turn[$department] ?? -1) + 1;

            return $pool[$turn[$department] % $pool->count()];
        };
        $departmentOf = fn (string $subject): string => match (true) {
            (bool) preg_match('/math/i', $subject) => 'Mathematics',
            (bool) preg_match('/science|physics|chemistry|biology|environment/i', $subject) && ! preg_match('/social|computer|political/i', $subject) => 'Science',
            (bool) preg_match('/english|tamil|hindi|sanskrit|french|language/i', $subject) => 'Languages',
            (bool) preg_match('/social|history|geography|political|economics|civics/i', $subject) => 'Social Science',
            (bool) preg_match('/computer|information|artificial/i', $subject) => 'Computer Science',
            (bool) preg_match('/physical|health|yoga|sport/i', $subject) => 'Physical Education',
            default => '',
        };

        $sections = Section::query()->with('schoolClass')->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy(fn (Section $s) => [$s->schoolClass->level, $s->name])->values();
        $young = $byDepartment->get('Pre-primary') ?? collect();
        $classTeachers = $teachers->reject(fn (Staff $s) => $s->department?->name === 'Pre-primary')->values();
        $usedYoung = 0;
        $usedOthers = 0;
        foreach ($sections as $section) {
            if ($chennai && $section->schoolClass->name === 'Class 6' && $section->name === 'B') {
                continue;
            }
            $youngest = in_array($section->schoolClass->stage, [ClassStage::PrePrimary], true) || $section->schoolClass->level <= 2;
            $classTeacher = $youngest && $usedYoung < $young->count() ? $young[$usedYoung++] : ($usedOthers < $classTeachers->count() ? $classTeachers[$usedOthers++] : null);
            if ($classTeacher !== null) {
                TeachingAllocation::query()->create(['academic_year_id' => $year->id, 'kind' => 'class_teacher', 'section_id' => $section->id, 'staff_id' => $classTeacher->id]);
            }
            foreach (SaveAllocations::subjectsOf($section) as $row) {
                $teacher = $section->schoolClass->stage === ClassStage::PrePrimary && $young->isNotEmpty() ? $young[$section->id % $young->count()] : $next($departmentOf($row->subject->name));
                TeachingAllocation::query()->create(['academic_year_id' => $year->id, 'kind' => 'subject', 'section_id' => $section->id, 'subject_id' => $row->subject_id, 'staff_id' => $teacher->id]);
            }
        }
        foreach (Batch::query()->with('subject')->where('academic_year_id', $year->id)->whereNull('archived_at')->get() as $batch) {
            $teacher = $next($batch->subject === null ? '' : $departmentOf($batch->subject->name));
            TeachingAllocation::query()->create(['academic_year_id' => $year->id, 'kind' => 'batch', 'batch_id' => $batch->id, 'staff_id' => $teacher->id]);
        }
    }

    /** The demo people who work at Chennai get the staff record of their post, linked to their sign-in (decision 103). */
    private function demoPeople(): void
    {
        $people = [
            ['Principal', 'Meenakshi Sundaram', 'female', '9840066666', 'meenakshi@srividya.example'],
            ['Accountant', 'Karthik Subramanian', 'male', '9840012345', 'karthik@srividya.example'],
            ['Nurse', 'Mary Joseph', 'female', '9840088888', 'mary@srividya.example'],
            ['TGT', 'Divya Krishnan', 'female', '9840011111', 'divya@srividya.example'],
        ];
        $context = app(Tenancy::class)->require();
        foreach ($people as [$designation, $name, $gender, $mobile, $email]) {
            $member = Staff::query()->with(['designation', 'department'])->orderBy('id')->get()
                ->first(fn (Staff $s) => $s->designation?->name === $designation && ($designation !== 'TGT' || $s->department?->name === 'Languages'));
            if ($member === null) {
                continue;
            }
            $member->forceFill(['full_name' => $name, 'gender' => $gender, 'mobile' => "+91{$mobile}", 'email' => $email])->save();
            app(UserDirectory::class)->staffMembership((int) $context->schoolId, $name, "+91{$mobile}", $email, $member->id);
        }
    }
}
