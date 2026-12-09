<?php

namespace Database\Seeders\Demo;

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Actions\AddCharge;
use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Actions\ApproveFeeStructure;
use App\Modules\Fees\Actions\GiveConcession;
use App\Modules\Fees\Actions\SaveConcessionType;
use App\Modules\Fees\Actions\SaveFeeHead;
use App\Modules\Fees\Actions\SaveFeeOption;
use App\Modules\Fees\Actions\SaveFeeStructure;
use App\Modules\Fees\Actions\SaveLateFeeRule;
use App\Modules\Fees\Actions\StructureInstallments;
use App\Modules\Fees\Counter\CashDeposits;
use App\Modules\Fees\Counter\Cheques;
use App\Modules\Fees\Counter\Receipts;
use App\Modules\Fees\Enums\AllocationOrder;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\InstallmentSchedule;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Gateway\GatewayAccounts;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\ConcessionType;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\GatewayAccount;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Payments\ChequeDetails;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Approvals\Approvals;
use App\Platform\Console\Actions\AssignRoles;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fees (decisions 111 and 112): Sri Vidya Chennai has the Fees module on and the usual fee heads,
 * collected for the trust into its SBI account, and fee structures for 2026-27: one for new
 * admissions and one per group of classes, asked for by Karthik (Accountant) and approved by
 * Meenakshi (Principal), except Classes 11 and 12, left as a draft. Approving them gives every
 * student their fee plans (decision 113); students of LKG to Class 7 take the optional Activity
 * Fee. Some students have concessions and 2026-27 has a late fee rule (decision 114); families have paid what has fallen due, or part of it (decision 118). Madurai keeps Fees off; Bharathi's plan does not include it.
 */
class DemoFeesSeeder extends Seeder
{
    /** Name, class codes, admission, then [fee head, amount for the year, schedule] (amounts in rupees). */
    private const STRUCTURES = [
        ['New admissions', ['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'], 'new', [['Admission Fee', '5000', 'annual'], ['Caution Deposit', '10000', 'annual']]],
        ['LKG and UKG', ['LKG', 'UKG'], 'all', [['Tuition Fee', '30000', 'terms'], ['Examination Fee', '900', 'terms'], ['Activity Fee', '1500', 'annual']]],
        ['Classes 1 to 5', ['1', '2', '3', '4', '5'], 'all', [['Tuition Fee', '42000', 'terms'], ['Examination Fee', '1500', 'terms'], ['Computer Fee', '3000', 'terms'], ['Activity Fee', '1500', 'annual']]],
        ['Classes 6 to 8', ['6', '7', '8'], 'all', [['Tuition Fee', '48000', 'terms'], ['Examination Fee', '1800', 'terms'], ['Computer Fee', '3600', 'terms'], ['Activity Fee', '1800', 'annual']]],
        ['Classes 9 and 10', ['9', '10'], 'all', [['Tuition Fee', '56000', 'terms'], ['Examination Fee', '2400', 'terms'], ['Computer Fee', '3600', 'terms']]],
        ['Classes 11 and 12', ['11', '12'], 'all', [['Tuition Fee', '65000', 'terms'], ['Examination Fee', '2400', 'terms'], ['Computer Fee', '4200', 'terms']]],
    ];

    /** Banks the families' cheques are drawn on. */
    private const BANKS = ['Indian Bank', 'Canara Bank', 'HDFC Bank', 'Indian Overseas Bank', 'ICICI Bank'];

    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();

        $tenancy->run(TenantContext::school($trust->id, $chennai->id), function () {
            $modules = app(Modules::class);
            if (! $modules->enabled('fees')) {
                $modules->switchOn('fees');
            }

            if (! FeeHead::query()->exists()) {
                $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
                $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
                app(AddUsualFeeHeads::class)->add($entity->ulid, $sbi->ulid, array_keys(UsualFeeHeads::all()));
            }
        });

        $users = app(UserDirectory::class);
        $karthik = $users->findByLogin('karthik@srividya.example');
        $meenakshi = $users->findByLogin('meenakshi@srividya.example');
        if ($karthik === null || $meenakshi === null) {
            return;
        }
        $asAccountant = TenantContext::school($trust->id, $chennai->id, userId: $karthik->id);
        $tenancy->run($asAccountant, fn () => $this->structures());
        $tenancy->run(TenantContext::school($trust->id, $chennai->id, userId: $meenakshi->id), function () use ($meenakshi) {
            $approvals = app(Approvals::class);
            foreach ($approvals->waitingFor($meenakshi->id)->where('workflow_key', 'fees.structure_approval')->get() as $request) {
                $approvals->approve($request, $meenakshi->id);
            }
        });
        // Approving gave every student their plans (decision 113); now the optional fees they take.
        $tenancy->run($asAccountant, fn () => $this->activityFees());
        // Concessions and the late fee rule (decision 114); Meenakshi approves those that wait for her.
        $tenancy->run($asAccountant, fn () => $this->concessions($karthik->id));
        $tenancy->run(TenantContext::school($trust->id, $chennai->id, userId: $meenakshi->id), function () use ($meenakshi) {
            $approvals = app(Approvals::class);
            foreach ($approvals->waitingFor($meenakshi->id)->where('workflow_key', 'fees.concession')->get() as $request) {
                $approvals->approve($request, $meenakshi->id);
            }
        });
        // A charge head for things sold or replaced, and one charge (decision 117).
        $tenancy->run($asAccountant, fn () => $this->charges($karthik->id));
        // What families have paid so far this year (decision 118).
        $tenancy->run($asAccountant, fn () => $this->payments());
        // Their receipts, numbered in the order they were paid (decision 120), and a cashier for the counter.
        $tenancy->run($asAccountant, fn () => $this->receipts());
        // A ₹500 bounce charge, and the cheques taken more than a week ago deposited and cleared (decision 122).
        $tenancy->run($asAccountant, fn () => $this->cheques());
        // The cash taken more than a week ago, paid into the State Bank account the next day (decision 123).
        $tenancy->run($asAccountant, fn () => $this->cash());
        // The trust's online payments go through the test gateway, which takes no money (decision 124).
        $tenancy->run($asAccountant, fn () => $this->gateway());
        $this->cashier($trust, $chennai);
    }

    /**
     * Payments for the dues fallen due, a few days after each due date, by cash, UPI, cheque or
     * NEFT: six students in ten have paid everything, two only the first term, one half of it and
     * one nothing. Brothers and sisters are paid for together by the guardian who pays, and one
     * student in twenty-five paid ₹1,000 more, kept as their advance. The trust's books start in
     * April 2027, so none of it is in the books.
     */
    private function payments(): void
    {
        if (Payment::query()->exists()) {
            return;
        }
        $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
        $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $today = FeeDay::today();
        $enrollments = StudentEnrollment::query()->with('student')->where('academic_year_id', $year->id)
            ->whereHas('student', fn ($q) => $q->where('is_rte', false))->orderBy('id')->get();
        $byStudent = $enrollments->keyBy('student_id');
        $payerOf = GuardianLink::query()->active()->where('is_fee_payer', true)->whereIn('student_id', $byStudent->keys())->orderBy('id')->get()
            ->unique('student_id')->pluck('guardian_id', 'student_id');
        $children = [];
        foreach ($payerOf as $studentId => $guardianId) {
            $children[(int) $guardianId][] = (int) $studentId;
        }
        $guardians = Guardian::query()->whereIn('id', $payerOf->values()->unique())->get()->keyBy('id');
        $modes = [PaymentMode::Cash, PaymentMode::UpiQr, PaymentMode::Cheque, PaymentMode::Cash, PaymentMode::Neft];
        $payments = app(Payments::class);
        $done = [];

        foreach ($enrollments->values() as $i => $enrollment) {
            if (isset($done[$enrollment->student_id])) {
                continue;
            }
            $guardianId = $payerOf->get($enrollment->student_id);
            $ids = $guardianId === null ? [$enrollment->student_id] : $children[(int) $guardianId];
            foreach ($ids as $id) {
                $done[$id] = true;
            }
            $band = $i % 10;
            if ($band === 9) {
                continue;
            }
            $dues = FeeDemand::query()->whereIn('student_id', $ids)->where('legal_entity_id', $entity->id)
                ->where('status', '<>', DemandStatus::Cancelled->value)->where('due_on', '<=', $today->toDateString())->get();
            $dates = $dues->pluck('due_on')->map(fn ($d) => $d->toDateString())->unique()->sort()->values();
            if ($band >= 6) {
                $dates = $dates->take(1);
            }
            foreach ($dates as $n => $date) {
                $owed = FeeDemand::query()->whereIn('student_id', $ids)->where('legal_entity_id', $entity->id)
                    ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])->where('due_on', '<=', $date)->get()
                    ->reduce(fn (BigDecimal $sum, FeeDemand $d) => $sum->plus($d->outstanding()), BigDecimal::zero());
                $amount = $band === 8 ? $owed->dividedBy(2, 0, RoundingMode::Down) : $owed;
                if ($i % 25 === 0 && $n === $dates->count() - 1) {
                    $amount = $amount->plus(1000);
                }
                if (! $amount->isPositive()) {
                    continue;
                }
                $mode = $modes[($i + $n) % count($modes)];
                $students = array_map(fn (int $id) => $byStudent[$id]->student, $ids);
                $payments->receive(new PaymentRequest(
                    students: $students,
                    entity: $entity,
                    amount: (string) $amount->toScale(2),
                    mode: $mode,
                    receivedOn: CarbonImmutable::parse($date)->addDays($i % 6)->min($today),
                    idempotencyKey: "demo-{$enrollment->ulid}-{$n}",
                    bankAccountId: $mode->intoBank() ? $sbi->id : null,
                    reference: match ($mode) {
                        PaymentMode::Cheque => (string) (412300 + $i),
                        PaymentMode::UpiQr => '6'.str_pad((string) (31402000 + $i * 7), 11, '0', STR_PAD_LEFT),
                        PaymentMode::Neft => 'SBIN2261'.str_pad((string) (88000 + $i), 8, '0', STR_PAD_LEFT),
                        default => null,
                    },
                    payer: $guardianId === null ? null : $guardians[$guardianId],
                    cheque: $mode->isCheque() ? new ChequeDetails(self::BANKS[$i % count(self::BANKS)], CarbonImmutable::parse($date)->addDays($i % 6)->min($today)) : null,
                ));
            }
        }
    }

    /** A receipt for every payment that has none: the demo payments, and those of a database loaded before receipts existed. */
    private function receipts(): void
    {
        $receipts = app(Receipts::class);
        foreach (Payment::query()->doesntHave('receipt')->orderBy('received_on')->orderBy('id')->get() as $payment) {
            DB::connection('tenant')->transaction(fn () => $receipts->issue($payment));
        }
    }

    /**
     * The trust charges ₹500 when a cheque bounces (the usual "Cheque Bounce Charge" fine head,
     * added to a database loaded before it existed). Cheques received more than a week ago were
     * deposited into the State Bank account the next day and cleared two days later; the rest are
     * still in hand, for the Accountant to deposit.
     */
    private function cheques(): void
    {
        $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
        $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
        $head = FeeHead::query()->where('name', 'Cheque Bounce Charge')->first();
        if ($head === null) {
            app(AddUsualFeeHeads::class)->add($entity->ulid, $sbi->ulid, ['cheque_bounce']);
            $head = FeeHead::query()->where('name', 'Cheque Bounce Charge')->firstOrFail();
        }
        $settings = FeeSettings::query()->first() ?? new FeeSettings(['allocation_order' => AllocationOrder::DueDate]);
        if ($settings->bounce_fee_head_id === null) {
            $settings->fill(['bounce_fee_head_id' => $head->id, 'bounce_charge' => '500.00'])->save();
        }

        $today = FeeDay::today();
        $cheques = app(Cheques::class);
        $old = Cheque::query()->with('payment')->where('status', Cheque::RECEIVED)
            ->whereHas('payment', fn ($q) => $q->where('received_on', '<', $today->subDays(7)->toDateString()))->get();
        foreach ($old->groupBy(fn (Cheque $c) => $c->payment->received_on->toDateString()) as $day => $group) {
            $on = CarbonImmutable::parse($day)->addDay();
            DB::connection('tenant')->transaction(fn () => $cheques->deposit($group, $sbi, $on));
            foreach ($group as $cheque) {
                DB::connection('tenant')->transaction(fn () => $cheques->clear($cheque, $on->addDays(2)));
            }
        }
    }

    /**
     * Each day's cash taken more than a week ago was paid into the State Bank account the next
     * day, with the bank's slip number; the last week's is still in hand, for the Accountant to
     * deposit. Once only: a database with deposits keeps them.
     */
    private function cash(): void
    {
        if (CashDeposit::query()->exists()) {
            return;
        }
        $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
        $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
        $week = FeeDay::today()->subDays(7)->toDateString();
        $days = Payment::query()->where('legal_entity_id', $entity->id)->where('mode', PaymentMode::Cash->value)->whereNull('cashier_session_id')
            ->doesntHave('reversal')->where('received_on', '<', $week)->orderBy('received_on')->get(['received_on', 'amount'])
            ->groupBy(fn (Payment $p) => $p->received_on->toDateString());
        $deposits = app(CashDeposits::class);
        foreach ($days as $day => $paid) {
            $amount = $paid->reduce(fn (BigDecimal $sum, Payment $p) => $sum->plus((string) $p->amount), BigDecimal::zero());
            $on = CarbonImmutable::parse($day)->addDay();
            $deposits->record($sbi, $on, (string) $amount->toScale(2), 'SBI-'.$on->format('ymd'), null, 'The day\'s counter cash');
        }
    }

    /** A test gateway account for the trust, settling into the State Bank account; a real Razorpay account replaces it. */
    private function gateway(): void
    {
        $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
        if (GatewayAccount::query()->where('legal_entity_id', $entity->id)->exists()) {
            return;
        }
        $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
        app(GatewayAccounts::class)->connect($entity, GatewayAccount::FAKE, 'fake_srividya_trust', 'fake-secret-not-real', 'fake-webhook-secret', $sbi);
    }

    /** Selvi Rajan takes fees at the Chennai counter (the Cashier role). */
    private function cashier(Organization $trust, School $chennai): void
    {
        $users = app(UserDirectory::class);
        if ($users->findByLogin('selvi@srividya.example') !== null) {
            return;
        }
        $selvi = $users->create('Selvi Rajan', '9840077777', 'selvi@srividya.example', DemoIdentitySeeder::PASSWORD);
        app(AssignRoles::class)->handle($users->grant($selvi, MemberType::Staff, $trust, $chennai), ['cashier']);
    }

    /** An "ID Card and Diary" charge head on Other Income, and a replacement ID card for a Class 5 student, due in a fortnight. */
    private function charges(int $karthikId): void
    {
        if (FeeHead::query()->where('name', 'ID Card and Diary')->exists()) {
            return;
        }
        $fine = FeeHead::query()->with(['legalEntity', 'bankAccount'])->where('name', 'Late Fee')->firstOrFail();
        $other = Account::query()->where('legal_entity_id', $fine->legal_entity_id)->where('code', '4190')->firstOrFail();
        $head = app(SaveFeeHead::class)->save(null, ['name' => 'ID Card and Diary', 'kind' => 'charge', 'legal_entity' => $fine->legalEntity->ulid,
            'bank_account' => $fine->bankAccount->ulid, 'account' => $other->ulid]);

        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $class5 = SchoolClass::query()->where('code', '5')->value('id');
        $enrollment = StudentEnrollment::query()->with(['academicYear', 'student'])->where('academic_year_id', $year->id)->where('school_class_id', $class5)
            ->whereHas('student', fn ($q) => $q->where('is_rte', false))->orderBy('id')->first();
        if ($enrollment !== null) {
            app(AddCharge::class)->add($enrollment, ['head' => $head->ulid, 'label' => 'Replacement ID card', 'amount' => '150',
                'due_on' => FeeDay::today()->addDays(14)->toDateString(), 'reason' => 'Lost the card on the annual day.'], $karthikId);
        }
    }

    /**
     * The usual kinds of concession; 10% off Tuition Fee for younger brothers and sisters in LKG to
     * Class 7 (under ₹5,000 a year, so approved at once), half Tuition Fee for a staff member's
     * child and ₹2,000 a term for a family in need (both for the Principal); and a late fee of ₹10
     * a day after a week, at most ₹500. Class 8 is left for the browser journeys.
     */
    private function concessions(int $karthikId): void
    {
        if (ConcessionType::query()->exists()) {
            return;
        }
        app(SaveConcessionType::class)->addUsual(array_keys(SaveConcessionType::USUAL));
        $types = ConcessionType::query()->pluck('ulid', 'name');
        $tuition = FeeHead::query()->where('name', 'Tuition Fee')->firstOrFail();
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->pluck('id', 'code');
        $enrollments = StudentEnrollment::query()->with(['student', 'academicYear'])->where('academic_year_id', $year->id)
            ->whereHas('student', fn ($q) => $q->where('is_rte', false))->orderBy('id')->get();
        $give = app(GiveConcession::class);
        $ask = function (StudentEnrollment $enrollment, string $type, string $mode, string $value, string $reason) use ($give, $types, $tuition, $year, $karthikId) {
            $give->ask($enrollment, ['type' => (string) $types[$type], 'head' => $tuition->ulid, 'mode' => $mode, 'value' => $value,
                'valid_from' => $enrollment->joined_on->max($year->starts_on)->toDateString(), 'reason' => $reason], $karthikId);
        };

        // Younger brothers and sisters: a child whose guardian also has an older child at the school this year.
        $juniors = $classes->only(['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7'])->values()->all();
        $byStudent = $enrollments->keyBy('student_id');
        $siblings = GuardianLink::query()->active()->whereIn('student_id', $byStudent->keys())->get()->groupBy('guardian_id')
            ->map(fn ($links) => $links->pluck('student_id')->unique()->sort()->values())->filter(fn ($ids) => $ids->count() > 1)
            ->flatMap(fn ($ids) => $ids->slice(1))->unique()->sort()->values();
        foreach ($siblings->map(fn (int $id) => $byStudent[$id])->filter(fn (StudentEnrollment $e) => in_array($e->school_class_id, $juniors, true))->take(4) as $enrollment) {
            $ask($enrollment, 'Sibling concession', 'percent', '10', 'Elder brother or sister studies here.');
        }

        $first = fn (string $code) => $enrollments->first(fn (StudentEnrollment $e) => $e->school_class_id === $classes[$code] && ! $siblings->contains($e->student_id));
        if (($ward = $first('6')) !== null) {
            $ask($ward, 'Staff ward concession', 'percent', '50', 'Mother teaches at the school.');
        }
        if (($need = $first('4')) !== null) {
            $ask($need, 'Need-based concession', 'fixed', '2000', 'Father lost his job this year; reviewed by the Principal.');
        }

        $fine = FeeHead::query()->where('name', 'Late Fee')->first();
        if ($fine !== null && ! LateFeeRule::query()->exists()) {
            app(SaveLateFeeRule::class)->save(null, ['academic_year' => $year->ulid, 'name' => 'Late payment', 'heads' => [], 'mode' => 'per_day',
                'amount' => '10.00', 'grace_days' => 7, 'cap_amount' => '500.00', 'fine_head' => $fine->ulid]);
        }
    }

    /** Students of LKG to Class 7 but RTE admissions take the optional Activity Fee from their first day; Class 8's choices are left to make by hand. */
    private function activityFees(): void
    {
        $activity = FeeHead::query()->where('name', 'Activity Fee')->first();
        if ($activity === null || StudentFeeOption::query()->exists()) {
            return;
        }
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->whereIn('code', ['LKG', 'UKG', '1', '2', '3', '4', '5', '6', '7'])->pluck('id');
        $save = app(SaveFeeOption::class);
        // RTE admissions are under no demo structure, so they have no Activity Fee to take.
        $enrollments = StudentEnrollment::query()->with('academicYear')->where('academic_year_id', $year->id)->whereIn('school_class_id', $classes)
            ->whereHas('student', fn ($q) => $q->where('is_rte', false))->orderBy('id')->get();
        foreach ($enrollments as $enrollment) {
            $save->save($enrollment, ['head' => $activity->ulid, 'starts_on' => $enrollment->joined_on->max($year->starts_on)->toDateString()]);
        }
    }

    /** The year's structures, each asked for approval but the last. */
    private function structures(): void
    {
        if (FeeStructure::query()->exists()) {
            return;
        }
        $year = AcademicYear::query()->where('is_current', true)->firstOrFail();
        $classes = SchoolClass::query()->pluck('ulid', 'code');
        $heads = FeeHead::query()->pluck('ulid', 'name');
        $save = app(SaveFeeStructure::class);
        $installments = app(StructureInstallments::class);

        foreach (self::STRUCTURES as $i => [$name, $codes, $admission, $lines]) {
            $structure = $save->create(['academic_year' => $year->ulid, 'name' => $name, 'applies_to' => [
                'classes' => array_map(fn (string $code) => (string) $classes[$code], $codes), 'streams' => [], 'mediums' => [], 'admission' => $admission, 'rte' => 'none',
            ]]);
            foreach ($lines as [$head, $amount, $schedule]) {
                $installments->addHead($structure, (string) $heads[$head], $amount, InstallmentSchedule::from($schedule), 10);
            }
            if ($i < count(self::STRUCTURES) - 1) {
                app(ApproveFeeStructure::class)->ask($structure);
            }
        }
    }
}
