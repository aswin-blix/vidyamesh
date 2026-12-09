<?php

namespace App\Modules\Fees\Controls;

use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\JournalEntry;
use App\Modules\Books\Models\JournalLine;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\DemandAdjustment;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Access\PermissionHolders;
use App\Platform\Messaging\Messaging;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Log;

/**
 * The nightly controls of document 10, Section 9 (decision 119): what Fees put in the books,
 * worked out again from the fee records, against the journal, for this school, in the books of
 * each entity with a basis whose books have started. Only the entries Fees posted are read (its
 * demands, adjustments, payments and advance entries), so the opening balances and other vouchers
 * do not count; the opening position is checked with the Accounting module later.
 *
 * - The Fees entries balance (trial balance).
 * - Fees Receivable, a student at a time (accrual): dues put in the books less what was paid on them
 *   ahead and put in the books then, less what was taken off them, less money put in the books on
 *   dues already accrued.
 * - Fees Received in Advance, a student at a time (accrual): money put in the books on dues not yet accrued.
 * - Advance Fees from Students, a student at a time: advance credits less debits put in the books.
 * - Caution Deposits: deposit dues put in the books (accrual), or money put in the books on them (cash).
 * - Cheques in Hand: cheques and drafts put in the books, less those cleared since (decision 122);
 *   a bounced one is taken back with its payment.
 * - Cash in Hand: cash payments put in the books, less cash deposits put in the books (decision 123).
 * - Money received: what payments put in the books, against the payments recorded in the books.
 * - Each due's paid and taken-off amounts against its allocations and adjustments.
 * - Receipt numbers, for every entity with receipts, books or not: each financial year's series
 *   has as many receipts as numbers it handed out, so none is missing (decision 123); the unique
 *   index already refuses a number twice.
 *
 * Gateway settlements come with M5.
 */
final class FeeControls
{
    public const CHECKS = ['trial_balance', 'fees_receivable', 'unearned_fees', 'advance_from_students', 'caution_deposits', 'cheques_in_hand', 'cash_in_hand', 'money_received', 'paid_amount', 'adjusted_amount', 'receipt_series'];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly PermissionHolders $holders,
        private readonly Messaging $messaging,
        private readonly Sequences $sequences,
    ) {}

    /**
     * Runs the checks; a difference is logged for the platform team and sent to the people who
     * manage the books.
     *
     * @return list<ControlFinding>
     */
    public function run(): array
    {
        $findings = $this->check();
        if ($findings === []) {
            return [];
        }
        $context = $this->tenancy->require();
        Log::error('The nightly fee controls found differences.', [
            'organization' => $context->organizationId, 'school' => $context->schoolId,
            'findings' => array_map(fn (ControlFinding $f) => $f->toArray(), $findings),
        ]);
        $checks = array_values(array_unique(array_map(fn (ControlFinding $f) => $f->check, $findings)));
        $this->messaging->toMembers($this->holders->memberships('accounting.books.manage'))
            ->template('fees.controls_failed', [
                'count' => count($findings),
                'date' => FeeDay::today()->format('d/m/Y'),
                'checks' => implode(', ', array_map(fn (string $c) => __("fees.controls.checks.{$c}"), $checks)),
            ])
            ->send();

        return $findings;
    }

    /** @return list<ControlFinding> */
    public function check(): array
    {
        $today = FeeDay::today();
        $ids = FeeDemand::query()->distinct()->pluck('legal_entity_id')->merge(Payment::query()->distinct()->pluck('legal_entity_id'))->unique()->all();
        $findings = [];
        foreach (LegalEntity::query()->whereIn('id', $ids)->orderBy('id')->get() as $entity) {
            $start = BooksStart::of($entity);
            if ($entity->accounting_basis === null || $start === null || $start->gt($today)) {
                continue;
            }
            array_push($findings, ...$this->entity($entity));
        }

        return [...$findings, ...$this->receiptSeries()];
    }

    /**
     * Each entity's receipt series, a financial year at a time: as many receipts as numbers taken.
     *
     * @return list<ControlFinding>
     */
    private function receiptSeries(): array
    {
        $findings = [];
        $years = Receipt::query()->distinct()->orderBy('legal_entity_id')->orderBy('financial_year')->get(['legal_entity_id', 'financial_year']);
        $names = LegalEntity::query()->whereIn('id', $years->pluck('legal_entity_id')->unique())->pluck('name', 'id');
        foreach ($years as $year) {
            $issued = Receipt::query()->where('legal_entity_id', $year->legal_entity_id)->where('financial_year', $year->financial_year)->count();
            $taken = $this->sequences->taken(FeesServiceProvider::RECEIPT_SERIES, $year->legal_entity_id, substr($year->financial_year, 2));
            if ($issued !== $taken) {
                $findings[] = new ControlFinding('receipt_series', "{$names->get($year->legal_entity_id)} ({$year->financial_year})", null, (string) $taken, (string) $issued);
            }
        }

        return $findings;
    }

    /** @return list<ControlFinding> */
    private function entity(LegalEntity $entity): array
    {
        $accrual = $entity->accounting_basis === AccountingBasis::Accrual;
        $student = (new Student)->getMorphClass();
        $zero = BigDecimal::zero();

        // What the fee records say.
        /** @var array<string, array<int, BigDecimal>> $want  per check, per student */
        $want = ['fees_receivable' => [], 'unearned_fees' => [], 'advance_from_students' => []];
        $deposits = $zero;
        $findings = [];
        $add = function (string $check, int $studentId, BigDecimal $amount) use (&$want): void {
            $want[$check][$studentId] = ($want[$check][$studentId] ?? BigDecimal::zero())->plus($amount);
        };

        FeeDemand::query()->where('legal_entity_id', $entity->id)->where('status', '<>', DemandStatus::Cancelled->value)
            ->with(['head', 'student', 'adjustments', 'allocations.payment', 'allocations.advanceEntry'])
            ->chunkById(500, function ($demands) use ($accrual, $add, &$deposits, &$findings, $entity): void {
                foreach ($demands as $d) {
                    /** @var FeeDemand $d */
                    $inBooks = $d->allocations->filter(fn (PaymentAllocation $a) => $a->inBooks());
                    $ahead = self::sum($inBooks->where('before_accrual', true)->pluck('amount'));
                    $after = self::sum($inBooks->where('before_accrual', false)->pluck('amount'));
                    $taken = self::sum($d->liveAdjustments()->map(fn (DemandAdjustment $a) => $a->amount));
                    $deposit = $d->head->kind === FeeHeadKind::Deposit;
                    if ($accrual) {
                        if ($d->accrual_entry_id !== null) {
                            $add('fees_receivable', $d->student_id, BigDecimal::of($d->amount)->minus($ahead)->minus($taken));
                            $deposits = $deposit ? $deposits->plus($d->amount) : $deposits;
                        }
                        $add('fees_receivable', $d->student_id, $after->negated());
                        if ($d->accrued_at === null) {
                            $add('unearned_fees', $d->student_id, $ahead);
                        }
                    } elseif ($deposit) {
                        $deposits = $deposits->plus($ahead)->plus($after);
                    }

                    // The cached totals.
                    $paid = self::sum($d->allocations->pluck('amount'));
                    if (! $paid->isEqualTo($d->paid_amount)) {
                        $findings[] = new ControlFinding('paid_amount', $entity->name, self::who($d->student), (string) $paid->toScale(2), (string) $d->paid_amount);
                    }
                    if (! $taken->isEqualTo($d->adjusted_amount)) {
                        $findings[] = new ControlFinding('adjusted_amount', $entity->name, self::who($d->student), (string) $taken->toScale(2), (string) $d->adjusted_amount);
                    }
                }
            });

        foreach (StudentAdvanceEntry::query()->where('legal_entity_id', $entity->id)->where('in_books', true)->get(['student_id', 'kind', 'amount']) as $e) {
            $add('advance_from_students', $e->student_id, $e->kind === AdvanceEntryKind::Credit ? BigDecimal::of($e->amount) : BigDecimal::of($e->amount)->negated());
        }
        // A cancelled receipt's payment and its reversal net to nothing in the books (decision 121).
        $payments = Payment::query()->where('legal_entity_id', $entity->id)->where('in_books', true)->doesntHave('reversal')->with('cheque')->get(['id', 'amount', 'mode']);
        $money = self::sum($payments->pluck('amount'));
        $cash = self::sum($payments->filter(fn (Payment $p) => $p->mode === PaymentMode::Cash)->pluck('amount'))
            ->minus(self::sum(CashDeposit::query()->where('legal_entity_id', $entity->id)->where('in_books', true)->pluck('amount')));
        $cheques = self::sum($payments->filter(fn (Payment $p) => $p->mode->isCheque() && $p->cheque?->status !== Cheque::CLEARED)->pluck('amount'));

        // What the books say, from the entries Fees posted for this school.
        $sources = [(new FeeDemand)->getMorphClass(), (new DemandAdjustment)->getMorphClass(), (new Payment)->getMorphClass(), (new StudentAdvanceEntry)->getMorphClass(), (new Cheque)->getMorphClass(), (new CashDeposit)->getMorphClass()];
        $entries = JournalEntry::query()->where('legal_entity_id', $entity->id)->where('school_id', $this->tenancy->require()->schoolId)
            ->whereIn('source_type', $sources)->pluck('source_type', 'id');
        // A reversing entry (a cancelled receipt, decision 121) gives money back: its credits count against what was received.
        $reversing = JournalEntry::query()->where('legal_entity_id', $entity->id)->where('school_id', $this->tenancy->require()->schoolId)
            ->where('source_type', (new Payment)->getMorphClass())->where('event_key', 'like', '%.reversed')->pluck('id')->flip();
        $mapped = AccountMapping::query()->where('legal_entity_id', $entity->id)
            ->whereIn('system_key', ['fees_receivable', 'unearned_fees', 'advance_from_students', 'cheques_in_hand', 'cash'])->pluck('account_id', 'system_key');
        $controls = $mapped->only(['fees_receivable', 'unearned_fees', 'advance_from_students'])->flip();
        $depositAccounts = FeeHead::query()->where('legal_entity_id', $entity->id)->where('kind', FeeHeadKind::Deposit->value)->pluck('account_id')->unique()->all();
        $paymentSource = (new Payment)->getMorphClass();

        /** @var array<string, array<int, BigDecimal>> $have */
        $have = ['fees_receivable' => [], 'unearned_fees' => [], 'advance_from_students' => []];
        $debits = $zero;
        $credits = $zero;
        $haveDeposits = $zero;
        $haveCheques = $zero;
        $haveCash = $zero;
        $haveMoney = $zero;
        JournalLine::query()->whereIn('journal_entry_id', JournalEntry::query()->select('id')->where('legal_entity_id', $entity->id)
            ->where('school_id', $this->tenancy->require()->schoolId)->whereIn('source_type', $sources))
            ->select(['id', 'journal_entry_id', 'account_id', 'debit', 'credit', 'party_type', 'party_id'])
            ->lazyById(2000)
            ->each(function (JournalLine $l) use (&$have, &$debits, &$credits, &$haveDeposits, &$haveCheques, &$haveCash, &$haveMoney, $controls, $mapped, $depositAccounts, $entries, $reversing, $paymentSource, $student): void {
                $net = BigDecimal::of($l->debit)->minus($l->credit);
                $debits = $debits->plus($l->debit);
                $credits = $credits->plus($l->credit);
                $check = $controls->get($l->account_id);
                if ($check !== null) {
                    $key = $l->party_type === $student ? (int) $l->party_id : 0;
                    // Receivable is a debit balance; the others are credit balances.
                    $have[$check][$key] = ($have[$check][$key] ?? BigDecimal::zero())->plus($check === 'fees_receivable' ? $net : $net->negated());
                }
                if (in_array($l->account_id, $depositAccounts, true)) {
                    $haveDeposits = $haveDeposits->minus($net);
                }
                if ($l->account_id === $mapped->get('cheques_in_hand')) {
                    $haveCheques = $haveCheques->plus($net);
                }
                if ($l->account_id === $mapped->get('cash')) {
                    $haveCash = $haveCash->plus($net);
                }
                if ($entries->get($l->journal_entry_id) === $paymentSource) {
                    $haveMoney = $reversing->has($l->journal_entry_id) ? $haveMoney->minus($l->credit) : $haveMoney->plus($l->debit);
                }
            });

        if (! $debits->isEqualTo($credits)) {
            $findings[] = new ControlFinding('trial_balance', $entity->name, null, (string) $debits->toScale(2), (string) $credits->toScale(2));
        }
        $names = null;
        foreach (array_keys($want) as $check) {
            if (! $mapped->has($check)) {
                continue;
            }
            foreach (array_unique([...array_keys($want[$check]), ...array_keys($have[$check])]) as $id) {
                $expected = $want[$check][$id] ?? $zero;
                $found = $have[$check][$id] ?? $zero;
                if (! $expected->isEqualTo($found)) {
                    $names ??= Student::query()->whereIn('id', array_unique([...array_keys($want['fees_receivable']), ...array_keys($want['unearned_fees']), ...array_keys($want['advance_from_students']),
                        ...array_keys($have['fees_receivable']), ...array_keys($have['unearned_fees']), ...array_keys($have['advance_from_students'])]))->get()->keyBy('id');
                    $findings[] = new ControlFinding($check, $entity->name, $id === 0 ? null : self::who($names->get($id)), (string) $expected->toScale(2), (string) $found->toScale(2));
                }
            }
        }
        if ($depositAccounts !== [] && ! $deposits->isEqualTo($haveDeposits)) {
            $findings[] = new ControlFinding('caution_deposits', $entity->name, null, (string) $deposits->toScale(2), (string) $haveDeposits->toScale(2));
        }
        if ($mapped->has('cheques_in_hand') && ! $cheques->isEqualTo($haveCheques)) {
            $findings[] = new ControlFinding('cheques_in_hand', $entity->name, null, (string) $cheques->toScale(2), (string) $haveCheques->toScale(2));
        }
        if ($mapped->has('cash') && ! $cash->isEqualTo($haveCash)) {
            $findings[] = new ControlFinding('cash_in_hand', $entity->name, null, (string) $cash->toScale(2), (string) $haveCash->toScale(2));
        }
        if (! $money->isEqualTo($haveMoney)) {
            $findings[] = new ControlFinding('money_received', $entity->name, null, (string) $money->toScale(2), (string) $haveMoney->toScale(2));
        }

        return $findings;
    }

    /** @param  iterable<mixed>  $amounts */
    private static function sum(iterable $amounts): BigDecimal
    {
        $sum = BigDecimal::zero();
        foreach ($amounts as $amount) {
            $sum = $sum->plus((string) $amount);
        }

        return $sum;
    }

    private static function who(?Student $student): ?string
    {
        return $student === null ? null : "{$student->full_name} ({$student->admission_no})";
    }
}
