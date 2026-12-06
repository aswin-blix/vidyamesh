<?php

namespace Database\Seeders\Demo;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\BatchKind;
use App\Modules\SchoolSetup\Enums\CalendarEntryKind;
use App\Modules\SchoolSetup\Enums\ClassStage;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Enums\RoomKind;
use App\Modules\SchoolSetup\Enums\SubjectKind;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\CalendarEntry;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\Room;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Shift;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\SchoolSetup\Structure\ClassPresets;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sri Vidya's legal entities and bank accounts (decision 79): the trust that runs the schools,
 * with its accounts, and its transport company, still waiting for its accounting basis.
 * Bharathi has none, so its checklist shows the go-live check failing.
 * Academic years (decision 81): Chennai has last year closed, this year current and next year
 * planned; Madurai has this year. Bharathi has none yet, for the setup to show.
 */
class DemoSchoolSetupSeeder extends Seeder
{
    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();

        $tenancy->run(TenantContext::organization($trust->id), function (): void {
            if (LegalEntity::query()->exists()) {
                return;
            }

            $educational = LegalEntity::query()->create([
                'name' => 'Sri Vidya Educational Trust',
                'kind' => LegalEntityKind::Trust,
                'pan' => 'AAATS1234F',
                'tan' => 'CHES12345A',
                'gstin' => '33AAATS1234F1Z0',
                'registration_no' => 'BK-IV 112/2004, Sub-Registrar, T. Nagar',
                'address' => '14, Bazaar Street, T. Nagar, Chennai 600017',
                'accounting_basis' => AccountingBasis::Accrual,
                'books_start_on' => CarbonImmutable::parse('2027-04-01'),
            ]);
            $this->account($educational, 'State Bank of India', 'T. Nagar', '30214567890', 'SBIN0001234', BankAccountType::Current);
            $this->account($educational, 'Indian Bank', 'Madurai Main', '6123452468', 'IDIB000M012', BankAccountType::Current);

            LegalEntity::query()->create([
                'name' => 'Sri Vidya Transport Services Private Limited',
                'kind' => LegalEntityKind::Company,
                'pan' => 'AAJCS5678K',
                'gstin' => '33AAJCS5678K1ZR',
                'address' => '3, Rajaji Road, Madurai 625001',
            ]);
        });

        foreach (['sri-vidya-chennai' => true, 'sri-vidya-madurai' => false] as $slug => $history) {
            $school = School::on('platform')->where('slug', $slug)->firstOrFail();
            $tenancy->run(TenantContext::school($trust->id, $school->id), function () use ($history) {
                $this->academicYears($history);
                $this->structure(senior: $history);
            });
        }
    }

    /** Tamil Nadu matriculation schools run June to April in three terms. */
    private function academicYears(bool $history): void
    {
        if (AcademicYear::query()->exists()) {
            return;
        }

        if ($history) {
            $this->year('2025-26', 2025, AcademicYearStatus::Closed);
        }
        $this->year('2026-27', 2026, AcademicYearStatus::Active);
        if ($history) {
            AcademicYear::query()->create(['name' => '2027-28', 'starts_on' => '2027-06-01', 'ends_on' => '2028-04-30']);
        }
    }

    /**
     * Classes, streams, shifts, houses and rooms (decision 85). Chennai runs LKG to Class 12 with
     * three streams in one shift; Madurai LKG to Class 10 in two shifts. Bharathi has none, so the
     * browser journey adds its classes.
     */
    private function structure(bool $senior): void
    {
        if (SchoolClass::query()->exists()) {
            return;
        }

        $next = null;
        foreach (array_reverse(ClassPresets::all()) as $preset) {
            if ($preset['level'] < -1 || (! $senior && $preset['level'] > 10)) {
                continue;
            }
            $next = SchoolClass::query()->create([...$preset, 'next_class_id' => $next?->id]);
        }

        if ($senior) {
            foreach ([['Science', 'SCI'], ['Commerce', 'COM'], ['Humanities', 'HUM']] as [$name, $code]) {
                Stream::query()->create(['name' => $name, 'code' => $code]);
            }
            Shift::query()->create(['name' => 'Regular', 'starts_at' => '08:15', 'ends_at' => '15:30', 'attendance_cutoff_at' => '08:45']);
        } else {
            Shift::query()->create(['name' => 'Morning', 'starts_at' => '07:30', 'ends_at' => '12:30', 'attendance_cutoff_at' => '08:00']);
            Shift::query()->create(['name' => 'Afternoon', 'starts_at' => '12:45', 'ends_at' => '17:15', 'attendance_cutoff_at' => '13:15']);
        }

        foreach (['Bharathi' => '#d32f2f', 'Tagore' => '#1976d2', 'Kalam' => '#388e3c', 'Vivekananda' => '#f9a825'] as $name => $colour) {
            House::query()->create(['name' => $name, 'colour' => $colour]);
        }
        foreach (range(101, $senior ? 114 : 108) as $number) {
            Room::query()->create(['name' => "Room {$number}", 'kind' => RoomKind::Classroom, 'capacity' => 40]);
        }
        foreach ($senior ? ['Physics Lab', 'Chemistry Lab', 'Biology Lab', 'Computer Lab'] : ['Science Lab', 'Computer Lab'] as $lab) {
            Room::query()->create(['name' => $lab, 'kind' => RoomKind::Lab, 'capacity' => 30]);
        }
        Room::query()->create(['name' => 'Assembly Hall', 'kind' => RoomKind::Hall, 'capacity' => 600]);

        $this->sections($senior);
        $this->subjects($senior);
        $this->batches($senior);
        $this->calendar($senior);
    }

    /**
     * This year's calendar as a Tamil Nadu school declares it: the national and state holidays,
     * the term breaks, a Saturday worked in place of Deepavali, special classes for the board
     * classes during Pongal, Sports Day and Annual Day; Chennai also lost a day to the monsoon.
     * Chennai is off on the second Saturday, Madurai on the second and fourth.
     */
    private function calendar(bool $senior): void
    {
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $year->update(['weekly_offs' => ['days' => [7], 'saturdays' => $senior ? [2] : [2, 4]]]);
        $board = SchoolClass::query()->whereIn('code', ['10', '12'])->orderBy('level')->pluck('id')->all();
        $entries = [
            [CalendarEntryKind::Holiday, 'Independence Day', '2026-08-15', null, null],
            [CalendarEntryKind::Holiday, 'Vinayakar Chathurthi', '2026-09-14', null, null],
            [CalendarEntryKind::Holiday, 'Quarterly holidays and Gandhi Jayanti', '2026-10-01', '2026-10-02', null],
            [CalendarEntryKind::Holiday, 'Ayutha Pooja and Vijayadasami', '2026-10-19', '2026-10-20', null],
            [CalendarEntryKind::Holiday, 'Deepavali', '2026-11-08', '2026-11-09', null],
            [CalendarEntryKind::WorkingDay, 'Working Saturday in place of Deepavali', '2026-11-14', null, null],
            [CalendarEntryKind::Event, 'Sports Day', '2026-12-12', null, null],
            [CalendarEntryKind::Holiday, 'Half-yearly holidays and Christmas', '2026-12-24', '2027-01-01', null],
            [CalendarEntryKind::Holiday, 'Pongal holidays', '2027-01-14', '2027-01-16', null],
            [CalendarEntryKind::WorkingDay, 'Special classes for the board exams', '2027-01-16', null, $board],
            [CalendarEntryKind::Holiday, 'Republic Day', '2027-01-26', null, null],
            [CalendarEntryKind::Event, 'Annual Day', '2027-02-06', null, null],
            ...($senior ? [[CalendarEntryKind::Closure, 'Heavy rain: closed on the Collector\'s order', '2026-11-25', null, null]] : []),
        ];
        foreach ($entries as [$kind, $title, $from, $to, $classes]) {
            CalendarEntry::query()->create(['academic_year_id' => $year->id, 'kind' => $kind, 'title' => $title, 'starts_on' => $from, 'ends_on' => $to ?? $from, 'applies_to' => $classes]);
        }
    }

    /**
     * This year's batches: second-language groups that meet apart from their sections, a
     * remedial class, two clubs and, in Chennai, a foundation class for the entrance tests.
     */
    private function batches(bool $senior): void
    {
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $subject = fn (string $name) => Subject::query()->where('name', $name)->value('id');
        $batches = [
            ['Class 6-8 Hindi', BatchKind::Language, 'Hindi'], ['Class 6-8 Tamil', BatchKind::Language, 'Tamil'],
            ['Class 9 Maths Remedial', BatchKind::Remedial, 'Mathematics'], ['Eco Club', BatchKind::Club, null], ['Junior Robotics Club', BatchKind::Club, null],
            ...($senior ? [['NEET Foundation 9-10', BatchKind::Foundation, 'Biology']] : []),
        ];
        foreach ($batches as [$name, $kind, $about]) {
            Batch::query()->create(['academic_year_id' => $year->id, 'name' => $name, 'kind' => $kind, 'subject_id' => $about === null ? null : $subject($about)]);
        }
    }

    /**
     * Subjects as a Tamil Nadu school runs them, and what each class takes this year: English,
     * Tamil or Hindi as the second language, Mathematics, Science and Social Science to Class 10;
     * in 11 and 12, English and a language for all, then each stream's own with an elective.
     */
    private function subjects(bool $senior): void
    {
        $subjects = [];
        foreach ([
            ['English', 'ENG', '184', SubjectKind::Language, null], ['Tamil', 'TAM', null, SubjectKind::Language, 'தமிழ்'],
            ['Hindi', 'HIN', '085', SubjectKind::Language, 'हिंदी'], ['Mathematics', 'MAT', '041', SubjectKind::Scholastic, 'கணிதம்'],
            ['Science', 'SCI', '086', SubjectKind::Scholastic, 'அறிவியல்'], ['Social Science', 'SST', '087', SubjectKind::Scholastic, 'சமூக அறிவியல்'],
            ['Physics', 'PHY', '042', SubjectKind::Scholastic, null], ['Chemistry', 'CHE', '043', SubjectKind::Scholastic, null],
            ['Biology', 'BIO', '044', SubjectKind::Scholastic, null], ['Computer Science', 'CSC', '083', SubjectKind::Scholastic, null],
            ['Accountancy', 'ACC', '055', SubjectKind::Scholastic, null], ['Business Studies', 'BST', '054', SubjectKind::Scholastic, null],
            ['Economics', 'ECO', '030', SubjectKind::Scholastic, null], ['Physical Education', 'PED', null, SubjectKind::CoScholastic, null],
            ['Art Education', 'ART', null, SubjectKind::CoScholastic, null],
        ] as [$name, $code, $board, $kind, $local]) {
            $subjects[$name] = Subject::query()->create(['name' => $name, 'code' => $code, 'board_code' => $board, 'kind' => $kind, 'name_local' => $local]);
        }

        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $take = function (SchoolClass $class, ?Stream $stream, array $list) use ($year, $subjects) {
            foreach (array_values($list) as $order => $item) {
                [$name, $group, $periods] = [...(array) $item, null, null];
                ClassSubject::query()->create([
                    'academic_year_id' => $year->id, 'school_class_id' => $class->id, 'stream_id' => $stream?->id,
                    'subject_id' => $subjects[$name]->id, 'elective_group' => $group, 'periods_per_week' => $periods, 'sort_order' => $order,
                ]);
            }
        };
        $language = fn (string $group) => [['Tamil', $group, 6], ['Hindi', $group, 6]];

        foreach (SchoolClass::query()->orderBy('level')->get() as $class) {
            match (true) {
                $class->level <= 0 => $take($class, null, [['English', null, 8], ['Tamil', null, 6], ['Mathematics', null, 6], 'Art Education']),
                $class->level <= 10 => $take($class, null, [['English', null, 7], ...$language('Second language'), ['Mathematics', null, 7], ['Science', null, 6], ['Social Science', null, 5], 'Physical Education']),
                default => $take($class, null, [['English', null, 5], ...$language('Language')]),
            };
            if ($class->level > 10) {
                foreach (Stream::query()->whereIn('code', ['SCI', 'COM'])->get() as $stream) {
                    $take($class, $stream, $stream->code === 'SCI'
                        ? [['Physics', null, 7], ['Chemistry', null, 7], ['Mathematics', null, 7], ['Biology', 'Elective', 7], ['Computer Science', 'Elective', 7]]
                        : [['Accountancy', null, 7], ['Business Studies', null, 7], ['Economics', null, 7], ['Mathematics', 'Elective', 7], ['Computer Science', 'Elective', 7]]);
                }
            }
        }
    }

    /**
     * The current year's sections. Chennai: two English-medium sections of each class to Class 10,
     * then Science and Commerce in 11 and 12, in one shift. Madurai: English medium in the morning
     * and Tamil medium in the afternoon, sharing each classroom.
     */
    private function sections(bool $senior): void
    {
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $rooms = Room::query()->where('kind', RoomKind::Classroom->value)->orderBy('name')->get()->values();
        $shifts = Shift::query()->orderBy('starts_at')->get()->values();
        $streams = Stream::query()->whereIn('code', ['SCI', 'COM'])->orderBy('name')->get();
        $add = fn (SchoolClass $class, string $name, array $more) => Section::query()->create([
            'academic_year_id' => $year->id, 'school_class_id' => $class->id, 'name' => $name, 'medium' => 'en', 'capacity' => 40, ...$more,
        ]);

        $room = 0;
        foreach (SchoolClass::query()->orderBy('level')->get() as $class) {
            if ($class->stage === ClassStage::SeniorSecondary) {
                foreach ($streams as $stream) {
                    $add($class, 'A', ['stream_id' => $stream->id, 'shift_id' => $shifts[0]->id, 'room_id' => $rooms[$room++]->id ?? null]);
                }
            } elseif ($senior) {
                foreach (['A', 'B'] as $name) {
                    $add($class, $name, ['shift_id' => $shifts[0]->id, 'room_id' => $rooms[$room++]->id ?? null]);
                }
            } else {
                $shared = $rooms[$room++]->id ?? null;
                $add($class, 'A', ['shift_id' => $shifts[0]->id, 'room_id' => $shared]);
                $add($class, 'B', ['shift_id' => $shifts[1]->id, 'medium' => 'ta', 'room_id' => $shared]);
            }
        }
    }

    private function year(string $name, int $from, AcademicYearStatus $status): void
    {
        $to = $from + 1;
        // Terms go in while the year is open; a closed year takes none.
        $year = AcademicYear::query()->create(['name' => $name, 'starts_on' => "{$from}-06-01", 'ends_on' => "{$to}-04-30", 'status' => AcademicYearStatus::Active, 'is_current' => $status === AcademicYearStatus::Active]);
        foreach ([['Term I', "{$from}-06-01", "{$from}-09-30"], ['Term II', "{$from}-10-03", "{$from}-12-23"], ['Term III', "{$to}-01-02", "{$to}-04-30"]] as [$term, $start, $end]) {
            $year->terms()->create(['name' => $term, 'starts_on' => $start, 'ends_on' => $end]);
        }
        if ($status === AcademicYearStatus::Closed) {
            $year->update(['status' => $status]);
        }
    }

    private function account(LegalEntity $entity, string $bank, string $branch, string $number, string $ifsc, BankAccountType $type): void
    {
        $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => $bank, 'branch' => $branch, 'ifsc' => $ifsc, 'account_type' => $type]);
        $account->setNumber($number);
        $account->save();
    }
}
