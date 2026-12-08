<?php

use App\Modules\Fees\Enums\ConcessionStatus;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\Fees\Support\LateFees;
use App\Modules\Guardians\Enums\Relation;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\SchoolSetup\Calendar\WorkingDays;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Shift;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\StaffQualification;
use App\Modules\Staff\Models\TeachingAllocation;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Identity\Models\Membership;
use App\Platform\Modules\Modules;
use App\Platform\Plans\Models\Feature;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Tenancy\Models\School;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoBooksSeeder;
use Database\Seeders\Demo\DemoFeesSeeder;
use Database\Seeders\Demo\DemoGuardiansSeeder;
use Database\Seeders\Demo\DemoIdentitySeeder;
use Database\Seeders\Demo\DemoPlansSeeder;
use Database\Seeders\Demo\DemoSchoolSetupSeeder;
use Database\Seeders\Demo\DemoStaffSeeder;
use Database\Seeders\Demo\DemoStudentsSeeder;

it('loads demo people who can sign in at their own schools, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoIdentitySeeder::class);

    $this->browser('sri-vidya-chennai.vidyamesh.localhost')
        ->post('/api/v1/auth/login', ['login' => '9876543210', 'password' => DemoIdentitySeeder::PASSWORD])
        ->assertOk()
        ->assertJsonCount(2, 'data.memberships')
        ->assertJsonPath('data.permissions', ['access.impersonation.view', 'access.role.manage', 'access.role.view', 'approvals.workflow.edit', 'approvals.workflow.view', 'audit.log.view', 'custom_fields.field.manage', 'custom_fields.field.view', 'data.export.personal', 'documents.template.edit', 'documents.template.view', 'guardians.link.end', 'guardians.own.view', 'guardians.profile.create', 'guardians.profile.edit', 'guardians.profile.view', 'imports.batch.run', 'messaging.log.view', 'messaging.template.edit', 'messaging.template.view', 'messaging.wallet.view', 'school.academic_year.manage', 'school.academic_year.view', 'school.calendar.cancel', 'school.calendar.manage', 'school.calendar.view', 'school.module.manage', 'school.module.view', 'school.profile.edit', 'school.profile.view', 'school.structure.archive', 'school.structure.manage', 'school.structure.view', 'sequences.series.edit', 'sequences.series.view', 'staff.allocation.manage', 'staff.department.manage', 'staff.directory.view', 'staff.profile.create', 'staff.profile.edit', 'staff.profile.relieve', 'staff.profile.view', 'staff.sensitive_field.view', 'students.basic.view', 'students.enrollment.edit', 'students.leaving.manage', 'students.own.view', 'students.profile.create', 'students.profile.edit', 'students.profile.view', 'students.promotion.manage', 'students.registers.print', 'students.sensitive_field.view', 'students.tc.view']);

    $this->browser('sri-vidya-chennai.vidyamesh.localhost')
        ->post('/api/v1/auth/login', ['login' => 'arun@bharathi.example', 'password' => DemoIdentitySeeder::PASSWORD])
        ->assertStatus(422);
});

it('gives Sri Vidya its legal entities, bank accounts, academic years and classes, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);

    $entities = LegalEntity::on('platform')->withCount('bankAccounts')->orderBy('name')->get();
    expect($entities->pluck('name')->all())->toBe(['Sri Vidya Educational Trust', 'Sri Vidya Transport Services Private Limited'])
        ->and($entities->pluck('bank_accounts_count')->all())->toBe([2, 0]);

    $years = AcademicYear::on('platform')->withCount('terms')->orderBy('school_id')->orderBy('starts_on')->get();
    expect($years->map(fn ($y) => "{$y->name} {$y->status->value}".($y->is_current ? ' current' : '')." {$y->terms_count}")->all())
        ->toBe(['2025-26 closed 3', '2026-27 active current 3', '2027-28 planned 0', '2026-27 active current 3']);

    $classes = SchoolClass::on('platform')->with('nextClass')->orderBy('school_id')->orderBy('level')->get()->groupBy('school_id')->values();
    expect($classes->map->count()->all())->toBe([14, 12])
        ->and($classes[0]->first()->code)->toBe('LKG')
        ->and($classes[0]->first()->nextClass->code)->toBe('UKG')
        ->and($classes[0]->last()->next_class_id)->toBeNull()
        ->and($classes[1]->last()->name)->toBe('Class 10')
        ->and(Stream::on('platform')->count())->toBe(3)
        ->and(Shift::on('platform')->orderBy('school_id')->orderBy('starts_at')->pluck('name')->all())->toBe(['Regular', 'Morning', 'Afternoon'])
        // Chennai: LKG to 10 in A and B, then Science A and Commerce A in 11 and 12; Madurai: LKG to 10 in A and B.
        ->and(Section::on('platform')->orderBy('school_id')->get()->groupBy('school_id')->map->count()->values()->all())->toBe([28, 24])
        ->and(Section::on('platform')->where('medium', 'ta')->count())->toBe(12)
        ->and(Subject::on('platform')->count())->toBe(30)
        ->and(Batch::on('platform')->orderBy('school_id')->get()->groupBy('school_id')->map->count()->values()->all())->toBe([6, 5])
        ->and(Batch::on('platform')->whereNull('subject_id')->count())->toBe(4)
        ->and(CalendarEntry::on('platform')->orderBy('school_id')->get()->groupBy('school_id')->map->count()->values()->all())->toBe([13, 12]);

    // Chennai's 2026-27: off on Sundays and the second Saturday, with its holidays and one rainy day.
    $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();
    $this->inSchool($chennai, function () {
        $days = WorkingDays::of(AcademicYear::query()->where('is_current', true)->firstOrFail());
        $classTen = SchoolClass::query()->where('code', '10')->value('id');
        expect($days->isOpen(CarbonImmutable::parse('2026-11-14')))->toBeTrue()
            ->and($days->isOpen(CarbonImmutable::parse('2026-11-25')))->toBeFalse()
            ->and($days->isOpen(CarbonImmutable::parse('2027-01-16')))->toBeFalse()
            ->and($days->isOpen(CarbonImmutable::parse('2027-01-16'), $classTen))->toBeTrue();
    });

    // Chennai's Class 11 Science: English and a language with all of Class 11, then its own five.
    $science = ClassSubject::on('platform')->with('subject')->whereHas('stream', fn ($q) => $q->where('code', 'SCI'))
        ->whereHas('schoolClass', fn ($q) => $q->where('code', '11'))->orderBy('sort_order')->get();
    expect($science->map(fn ($r) => $r->subject->name.($r->elective_group ? " ({$r->elective_group})" : ''))->all())
        ->toBe(['Physics', 'Chemistry', 'Mathematics', 'Biology (Elective)', 'Computer Science (Elective)']);
});

it('refuses to load demo data in production', function () {
    app()->detectEnvironment(fn () => 'production');

    // Called directly: db:seed itself also stops at a confirmation prompt in production.
    expect(fn () => app(DemoIdentitySeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'never be loaded in production');
});

it('admits about 600 students into Sri Vidya\'s sections, numbered in the order they joined, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStudentsSeeder::class);
    $this->seed(DemoStudentsSeeder::class);

    $students = Student::on('platform')->orderBy('school_id')->get()->groupBy('school_id')->values();
    expect($students->map->count()->all())->toBe([364, 240])
        ->and(StudentEnrollment::on('platform')->count())->toBe(604);

    $chennai = $students[0]->sortBy('admission_no')->values();
    expect($chennai->first()->admission_no)->toBe('0001')
        ->and($chennai->first()->admission_date->toDateString())->toBe($chennai->min(fn ($s) => $s->admission_date->toDateString()))
        ->and($chennai->last()->admission_no)->toBe('0364')
        ->and($chennai->last()->admission_date->year)->toBe(2026);

    // Madurai's Tamil-medium sections: every name also in Tamil.
    $madurai = School::on('platform')->where('slug', 'sri-vidya-madurai')->firstOrFail();
    $this->inSchool($madurai, function () {
        $tamil = StudentEnrollment::query()->with('student')->whereHas('section', fn ($q) => $q->where('medium', 'ta'))->get();
        expect($tamil)->toHaveCount(120)
            ->and($tamil->every(fn ($e) => $e->student->name_local !== null))->toBeTrue()
            // Everyone in the year's first days, or later the same June.
            ->and($tamil->every(fn ($e) => $e->joined_on->toDateString() >= '2026-06-01'))->toBeTrue();
    });

    // Class lists (decision 92): every section numbered 1 to 13 with houses and choices, except Chennai's Class 6 B.
    $this->inSchool(School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail(), function () {
        $bySection = StudentEnrollment::query()->with(['section.schoolClass', 'section.stream', 'choices'])->get()->groupBy(fn ($e) => $e->section->label());
        expect($bySection['Class 6 B']->whereNotNull('roll_no'))->toHaveCount(0)
            ->and($bySection['Class 6 A']->pluck('roll_no')->sort()->values()->all())->toBe(range(1, 13))
            ->and($bySection['Class 6 A']->every(fn ($e) => $e->house_id !== null && $e->choices->count() === 1))->toBeTrue();
        $members = BatchStudent::query()->with('batch')->get()->countBy(fn ($m) => $m->batch->name);
        expect($members['Class 6-8 Tamil'] + $members['Class 6-8 Hindi'])->toBe(5 * 13)
            ->and($members['Eco Club'])->toBeGreaterThan(0);
    });
});

it('gives every demo student a father and a mother, some brothers and sisters, one family at both campuses and one custody restriction', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStudentsSeeder::class);
    $this->seed(DemoGuardiansSeeder::class);
    $this->seed(DemoGuardiansSeeder::class);

    $links = GuardianLink::on('platform')->get();
    expect($links)->toHaveCount(2 * 604)
        ->and($links->groupBy('student_id')->every(fn ($l) => $l->where('is_primary_contact', true)->count() === 1))->toBeTrue()
        ->and($links->where('custody_restricted', true))->toHaveCount(1);
    // Fathers with more than one child, and one with a child at each campus.
    $fathers = $links->where('relation', Relation::Father)->groupBy('guardian_id');
    expect($fathers->filter(fn ($l) => $l->count() > 1)->count())->toBeGreaterThan(20)
        ->and($fathers->filter(fn ($l) => $l->pluck('school_id')->unique()->count() === 2))->toHaveCount(1)
        ->and(Guardian::on('platform')->count())->toBeLessThan(2 * 604);
});

it('gives Sri Vidya its staff with departments and designations, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStaffSeeder::class);
    $this->seed(DemoStaffSeeder::class);

    $staff = Staff::on('platform')->with('designation')->orderBy('school_id')->orderBy('id')->get()->groupBy('school_id')->values();
    expect($staff->map->count()->all())->toBe([35, 24])
        ->and($staff[0]->first()->full_name)->toBe('Meenakshi Sundaram')
        ->and($staff[0]->first()->designation->name)->toBe('Principal')
        ->and($staff[0]->first()->employee_code)->toBe('001')
        ->and($staff[0]->where('status.value', 'relieved')->count())->toBe(1)
        ->and($staff[1]->first()->full_name)->toBe('R. Chandrasekaran')
        // Teachers report to the vice principal; nobody reports to themselves.
        ->and($staff->flatten()->filter(fn (Staff $s) => $s->reports_to_staff_id === $s->id))->toHaveCount(0)
        // Part B (decision 101): teachers' degrees and B.Ed; most police verified, a few not.
        ->and(StaffQualification::on('platform')->where('title', 'B.Ed')->count())->toBe($staff->flatten()->filter(fn (Staff $s) => $s->staff_type->value === 'teaching' && $s->status->value === 'active')->count())
        ->and($staff[0]->whereNull('police_verified_on')->count())->toBeGreaterThan(0)->toBeLessThan(15)
        ->and($staff[0]->first()->pan_last4)->not->toBeNull();

    // Part D (decision 103): the demo people at Chennai are linked to their staff records.
    $linked = Membership::on('platform')->where('school_id', $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->value('id'))
        ->where('member_type', 'staff')->whereNotNull('member_id')->with('user')->get()->map(fn ($m) => $m->user->name)->sort()->values()->all();
    expect($linked)->toBe(['Divya Krishnan', 'Karthik Subramanian', 'Mary Joseph', 'Meenakshi Sundaram']);

    // Part C (decision 102): every subject of every section has a teacher, except Chennai's 6 B, left for trying it by hand.
    $sixB = Section::on('platform')->where('school_id', $chennai)->where('name', 'B')
        ->whereIn('school_class_id', SchoolClass::on('platform')->where('school_id', $chennai)->where('name', 'Class 6')->pluck('id'))->value('id');
    $allocations = TeachingAllocation::on('platform')->get();
    expect($allocations->where('section_id', $sixB))->toHaveCount(0)
        ->and($allocations->where('kind.value', 'class_teacher')->count())->toBe(37)
        ->and($allocations->where('kind.value', 'batch')->count())->toBe(Batch::on('platform')->whereNull('archived_at')->count())
        ->and($allocations->where('kind.value', 'subject')->groupBy(fn ($a) => "{$a->section_id}|{$a->subject_id}")->filter(fn ($g) => $g->count() > 1))->toHaveCount(0);
});

it('switches Fees on at Chennai with the usual fee heads for the trust, and can be run twice', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoPlansSeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoBooksSeeder::class);
    $this->seed(DemoFeesSeeder::class);
    $this->seed(DemoFeesSeeder::class);

    $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();
    $madurai = School::on('platform')->where('slug', 'sri-vidya-madurai')->firstOrFail();
    $this->inSchool($chennai, function () {
        $heads = FeeHead::query()->with(['legalEntity', 'bankAccount', 'group'])->orderBy('allocation_priority')->get();
        expect(app(Modules::class)->enabled('fees'))->toBeTrue()
            ->and($heads->pluck('name')->all())->toBe(['Admission Fee', 'Caution Deposit', 'Tuition Fee', 'Term Fee', 'Examination Fee', 'Computer Fee', 'Activity Fee', 'Transport Fee', 'Late Fee', 'Cheque Bounce Charge', 'ID Card and Diary'])
            ->and($heads->pluck('legalEntity.name')->unique()->all())->toBe(['Sri Vidya Educational Trust'])
            ->and($heads->pluck('bankAccount.bank_name')->unique()->all())->toBe(['State Bank of India'])
            ->and(FeeGroup::query()->orderBy('sort_order')->pluck('name')->all())->toBe(['Admission', 'Deposits', 'Tuition', 'Activities', 'Transport', 'Fines']);

        // 2026-27's structures, approved by the Principal but the last, a draft.
        $structures = FeeStructure::query()->with('items')->orderBy('id')->get();
        expect($structures->map(fn (FeeStructure $s) => "{$s->name}: {$s->status->value}")->all())->toBe([
            'New admissions: approved', 'LKG and UKG: approved', 'Classes 1 to 5: approved', 'Classes 6 to 8: approved', 'Classes 9 and 10: approved', 'Classes 11 and 12: draft',
        ])
            ->and($structures[4]->items->sum('amount'))->toEqual(62000)
            ->and($structures[4]->items->pluck('due_on')->map->toDateString()->unique()->values()->all())->toBe(['2026-06-10', '2026-10-10', '2027-01-10']);
    });
    $this->inSchool($madurai, fn () => expect(app(Modules::class)->enabled('fees'))->toBeFalse()->and(FeeHead::query()->count())->toBe(0));
});

it('gives each Chennai student the fees of the approved structures for their class, none to RTE admissions, and Activity Fee to LKG to Class 7 (decision 113)', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoPlansSeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStudentsSeeder::class);
    $this->seed(DemoBooksSeeder::class);
    $this->seed(DemoFeesSeeder::class);
    $this->seed(DemoFeesSeeder::class);

    $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();
    $this->inSchool($chennai, function () {
        $enrollments = StudentEnrollment::query()->with(['schoolClass', 'student'])->get()->keyBy('id');
        $plans = StudentFeePlan::query()->with('structure')->get()->groupBy('student_enrollment_id');
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $wrong = $enrollments->filter(function (StudentEnrollment $e) use ($plans, $year) {
            $expected = match (true) {
                in_array($e->schoolClass->code, ['LKG', 'UKG'], true) => ['LKG and UKG'],
                in_array($e->schoolClass->code, ['1', '2', '3', '4', '5'], true) => ['Classes 1 to 5'],
                in_array($e->schoolClass->code, ['6', '7', '8'], true) => ['Classes 6 to 8'],
                in_array($e->schoolClass->code, ['9', '10'], true) => ['Classes 9 and 10'],
                default => [],
            };
            // New to the school: admitted for this year, as the demo's June 2026 admissions are.
            if ($e->student->admission_date->gte($year->starts_on->subMonths(6))) {
                $expected[] = 'New admissions';
            }
            // Every demo structure leaves out RTE admissions.
            if ($e->student->is_rte) {
                $expected = [];
            }
            $got = $plans->get($e->id, collect())->map(fn (StudentFeePlan $p) => $p->structure->name)->sort()->values()->all();
            sort($expected);

            return $got !== $expected;
        });
        expect($wrong)->toHaveCount(0)
            ->and(StudentFeePlan::query()->where('basis', 'joined')->whereNull('ends_on')->count())->toBe(StudentFeePlan::query()->count())
            ->and($plans->flatten()->pluck('structure.name')->unique()->sort()->values()->all())
            ->toBe(['Classes 1 to 5', 'Classes 6 to 8', 'Classes 9 and 10', 'LKG and UKG', 'New admissions']);

        $juniors = $enrollments->filter(fn (StudentEnrollment $e) => ! $e->student->is_rte && in_array($e->schoolClass->code, ['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7'], true));
        expect($enrollments->filter(fn (StudentEnrollment $e) => $e->student->is_rte))->not->toBeEmpty();
        expect(StudentFeeOption::query()->count())->toBe($juniors->count())
            ->and(StudentFeeOption::query()->pluck('student_enrollment_id')->sort()->values()->all())->toBe($juniors->keys()->sort()->values()->all());
    });
});

it('gives younger brothers and sisters, a staff ward and a family in need their concessions, all approved, and 2026-27 a late fee rule (decision 114)', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoPlansSeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStudentsSeeder::class);
    $this->seed(DemoGuardiansSeeder::class);
    $this->seed(DemoBooksSeeder::class);
    $this->seed(DemoFeesSeeder::class);
    $this->seed(DemoFeesSeeder::class);

    $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();
    $this->inSchool($chennai, function () {
        $concessions = StudentConcession::query()->with(['type', 'head', 'enrollment.schoolClass'])->get();
        $kinds = $concessions->countBy(fn (StudentConcession $c) => $c->type->name);
        expect(ConcessionType::query()->pluck('name')->sort()->values()->all())
            ->toBe(['Merit scholarship', 'Need-based concession', 'Sibling concession', 'Staff ward concession'])
            ->and($kinds->get('Sibling concession'))->toBe(4)
            ->and($kinds->get('Staff ward concession'))->toBe(1)
            ->and($kinds->get('Need-based concession'))->toBe(1)
            ->and($concessions->every(fn (StudentConcession $c) => $c->status === ConcessionStatus::Approved && $c->head?->name === 'Tuition Fee'))->toBeTrue()
            ->and($concessions->contains(fn (StudentConcession $c) => $c->enrollment->schoolClass->code === '8'))->toBeFalse()
            ->and(ApprovalRequest::query()->where('workflow_key', 'fees.concession')->where('status', 'pending')->exists())->toBeFalse();

        // Each younger child shares a guardian with an older one at the school.
        $siblings = $concessions->filter(fn (StudentConcession $c) => $c->type->name === 'Sibling concession');
        foreach ($siblings as $c) {
            $guardians = GuardianLink::query()->where('student_id', $c->enrollment->student_id)->pluck('guardian_id');
            expect(GuardianLink::query()->whereIn('guardian_id', $guardians)->where('student_id', '<', $c->enrollment->student_id)->exists())->toBeTrue();
        }

        $rule = LateFeeRule::query()->with('fineHead')->sole();
        expect($rule->fineHead->name)->toBe('Late Fee')
            ->and(LateFees::amount($rule, 7))->toBe('0.00')
            ->and(LateFees::amount($rule, 10))->toBe('30.00')
            ->and(LateFees::amount($rule, 90))->toBe('500.00');
    });
});

it('raises each Chennai student\'s dues from their fees, with their concessions taken off, none in books that start later, one charge, and what families have paid (decisions 116 to 118)', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoPlansSeeder::class);
    $this->seed(DemoSchoolSetupSeeder::class);
    $this->seed(DemoStudentsSeeder::class);
    $this->seed(DemoGuardiansSeeder::class);
    $this->seed(DemoBooksSeeder::class);
    $this->seed(DemoFeesSeeder::class);
    $this->seed(DemoFeesSeeder::class);

    $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();
    $this->inSchool($chennai, function () {
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $facts = EnrollmentFacts::load($year);
        $plans = StudentFeePlan::query()->with('structure.items.head')->get()->groupBy('student_enrollment_id');
        $options = StudentFeeOption::query()->get()->groupBy('student_enrollment_id');
        $concessions = StudentConcession::query()->get()->groupBy('student_enrollment_id');
        $demands = FeeDemand::query()->where('source', 'structure')->get()->groupBy('student_enrollment_id');

        // Every student's dues come to what their plans charge, less their concessions.
        $wrong = $facts->filter(function ($fact, $id) use ($plans, $options, $concessions, $demands) {
            $lines = PlanCharges::lines($fact, $plans->get($id, collect()), $options->get($id, collect()), $concessions->get($id, collect()));
            $mine = $demands->get($id, collect());

            return $mine->count() !== collect($lines)->where('amount', '!=', '0.00')->count()
                || (string) $mine->sum(fn ($d) => (float) $d->amount) !== (string) (float) PlanCharges::total($lines, 'amount')
                || (string) $mine->sum(fn ($d) => (float) $d->adjusted_amount) !== (string) (float) PlanCharges::total($lines, 'concession');
        });
        expect($wrong)->toHaveCount(0)
            ->and(FeeDemand::query()->count())->toBeGreaterThan(2000)
            ->and(FeeDemand::query()->where('adjusted_amount', '>', 0)->count())->toBeGreaterThan(0)
            ->and(FeeDemand::query()->where('status', 'cancelled')->exists())->toBeFalse();

        // The trust's books start in April 2027: this year's dues that have begun are accrued, in the opening balances, with no entry.
        $today = CarbonImmutable::now('Asia/Kolkata')->toDateString();
        expect(FeeDemand::query()->where('accrual_on', '<=', $today)->whereNull('accrued_at')->exists())->toBeFalse()
            ->and(FeeDemand::query()->whereNotNull('accrual_entry_id')->exists())->toBeFalse()
            ->and(FeeDemand::query()->where('accrual_on', '>', $today)->whereNotNull('accrued_at')->exists())->toBeFalse();

        // A charge head for things sold or replaced, and a Class 5 student's replacement ID card (decision 117).
        $charge = FeeDemand::query()->with(['head', 'enrollment.schoolClass'])->where('source', 'charge')->sole();
        expect($charge->head->name)->toBe('ID Card and Diary')->and($charge->head->kind->value)->toBe('charge')
            ->and($charge->label)->toBe('Replacement ID card')->and((string) $charge->amount)->toBe('150.00')
            ->and($charge->enrollment->schoolClass->code)->toBe('5')->and($charge->status->value)->toBe('open');

        // What families have paid (decision 118): once, though the seeder ran twice; before the books start, so not in them.
        $payments = Payment::query()->with(['allocations', 'advanceEntries'])->get();
        expect($payments->count())->toBeGreaterThan(300)
            ->and($payments->where('in_books', true))->toHaveCount(0)
            ->and($payments->pluck('idempotency_key')->unique()->count())->toBe($payments->count());
        // Each payment is what it settled plus what it left over; each due's paid amount is what was allocated to it.
        $off = $payments->filter(fn (Payment $p) => (float) $p->amount !== (float) $p->allocations->sum(fn ($a) => (float) $a->amount) + (float) $p->advanceEntries->sum(fn ($e) => (float) $e->amount));
        expect($off)->toHaveCount(0)
            ->and(round((float) FeeDemand::query()->sum('paid_amount'), 2))->toBe(round((float) PaymentAllocation::query()->sum('amount'), 2));
        // Paid in full, in part and not at all; families paid for together; a few advances of ₹1,000.
        foreach (['paid', 'part_paid', 'open'] as $status) {
            expect(FeeDemand::query()->where('source', 'structure')->where('status', $status)->where('due_on', '<=', $today)->exists())->toBeTrue();
        }
        expect($payments->filter(fn (Payment $p) => $p->allocations->pluck('student_id')->unique()->count() > 1 && $p->payer_guardian_id !== null)->count())->toBeGreaterThan(0)
            ->and(StudentAdvanceEntry::query()->where('kind', 'credit')->where('amount', '1000.00')->count())->toBeGreaterThan(0)
            ->and($payments->pluck('mode')->map(fn ($m) => $m->value)->unique()->sort()->values()->all())->toBe(['cash', 'cheque', 'neft', 'upi_qr']);
    });
});

it('includes Fees in sample plans seeded before the module existed', function () {
    $this->seed(DemoIdentitySeeder::class);
    $this->seed(DemoPlansSeeder::class);
    $standard = Plan::on('platform')->where('code', 'sample-standard')->firstOrFail();
    $fees = Feature::on('platform')->where('key', 'fees')->firstOrFail();
    PlanFeature::on('platform')->where('plan_id', $standard->id)->where('feature_id', $fees->id)->firstOrFail()->forceFill(['enabled' => false])->save();

    $this->seed(DemoPlansSeeder::class);

    expect(PlanFeature::on('platform')->where('plan_id', $standard->id)->where('feature_id', $fees->id)->value('enabled'))->toBeTrue()
        ->and(Plan::on('platform')->count())->toBe(3);
});
